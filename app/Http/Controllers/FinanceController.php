<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\FinanceReportService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness, FinanceReportService $reports): Response
    {
        $business = $currentBusiness->get();
        [$from, $to] = $this->range($request);

        return Inertia::render('Finance/Overview', [
            'summary' => $reports->summary($business, $from, $to),
            'transactions' => $reports->transactions($business, $from, $to)->take(30),
            'tax' => $reports->summary($business, $from, $to),
            'customerBalances' => $reports->report($business, 'customer-balances', $from, $to)['rows'],
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'currency' => $business->currency,
        ]);
    }

    public function expenses(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $query = $business->expenses()->with(['category:id,name,color', 'location:id,name', 'creator:id,name'])
            ->when($request->filled('category'), fn ($q) => $q->where('expense_category_id', $request->integer('category')))
            ->when($request->filled('location'), fn ($q) => $q->where('location_id', $request->integer('location')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('expense_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('expense_date', '<=', $request->date('to')))
            ->latest('expense_date');

        return Inertia::render('Finance/Expenses', [
            'expenses' => $query->paginate(25)->withQueryString(),
            'total' => (float) (clone $query)->sum('amount'),
            'categories' => $business->expenseCategories()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'color']),
            'locations' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->get(['id', 'name']),
            'defaults' => ['date' => today()->toDateString(), 'currency' => $business->currency, 'location_id' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->value('id')],
            'filters' => $request->only(['category', 'location', 'from', 'to']),
            'currency' => $business->currency,
        ]);
    }

    public function storeExpense(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999999.99'],
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('business_id', $business->getKey())],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos', 'card', 'other'])],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())],
            'expense_date' => ['nullable', 'date', 'before_or_equal:today'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,webp', 'max:5120'],
        ]);
        $path = $request->file('receipt')?->store('expense-receipts/'.$business->getKey(), 'local');
        $expense = $business->expenses()->create([
            ...collect($validated)->except('receipt')->all(), 'currency' => $business->currency,
            'expense_date' => $validated['expense_date'] ?? today(), 'tax_amount' => $validated['tax_amount'] ?? 0,
            'receipt_path' => $path, 'created_by' => $request->user()->getKey(),
        ]);
        $auditLogger->log('expense.created', $business, $request->user(), $expense, newValues: $expense->only(['description', 'amount', 'payment_method', 'expense_date']));

        return back()->with('success', 'Expense saved.');
    }

    public function storeCategory(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('expense_categories')->where('business_id', $business->getKey())], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $business->expenseCategories()->create([...$validated, 'color' => $validated['color'] ?? '#FE6207']);

        return back()->with('success', 'Expense category added.');
    }

    public function destroyExpense(Request $request, string $expense, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->expenses()->findOrFail($expense);
        $auditLogger->log('expense.deleted', $business, $request->user(), $item, oldValues: $item->only(['description', 'amount', 'expense_date']));
        if ($item->receipt_path) {
            Storage::disk('local')->delete($item->receipt_path);
        }
        $item->delete();

        return back()->with('success', 'Expense removed. The change remains in the audit log.');
    }

    public function receipt(string $expense, CurrentBusiness $currentBusiness): StreamedResponse
    {
        $item = $currentBusiness->get()->expenses()->findOrFail($expense);
        abort_unless($item->receipt_path && Storage::disk('local')->exists($item->receipt_path), 404);

        return Storage::disk('local')->download($item->receipt_path);
    }

    private function range(Request $request): array
    {
        $validated = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [isset($validated['from']) ? now()->parse($validated['from'])->startOfDay() : now()->startOfMonth(), isset($validated['to']) ? now()->parse($validated['to'])->endOfDay() : now()->endOfDay()];
    }
}
