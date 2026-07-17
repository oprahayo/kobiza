<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\PaymentService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $payments = $business->payments()->with(['customer:id,name,company_name', 'allocations.invoice:id,invoice_number', 'receipt:id,payment_id,receipt_number'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('method'), fn ($query) => $query->where('method', $request->string('method')))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Payments/Index', ['payments' => $payments, 'filters' => $request->only(['status', 'method']), 'currency' => $business->currency]);
    }

    public function store(Request $request, string $invoice, CurrentBusiness $currentBusiness, PaymentService $payments): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->findOrFail($invoice);
        $validated = $request->validate([
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:99999999999.99'],
            'payments.*.method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos'])],
            'payments.*.status' => ['required', Rule::in(['confirmed', 'pending'])],
            'payments.*.reference' => ['nullable', 'string', 'max:120'],
            'payments.*.notes' => ['nullable', 'string', 'max:1000'],
            'payments.*.proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $submittedTotal = collect($validated['payments'])->sum(fn ($payment) => (float) $payment['amount']);
        if ($submittedTotal > (float) $item->balance_total) {
            return back()->withErrors(['payments' => 'Split payment total cannot exceed the invoice balance.'])->withInput();
        }

        foreach ($validated['payments'] as $index => $paymentData) {
            $proof = $request->file("payments.{$index}.proof");
            $payments->record($business, $item->fresh(), $request->user(), [
                ...$paymentData,
                'proof_path' => $proof?->store('payment-proofs/'.$business->getKey(), 'local'),
                'payment_date' => now(),
            ]);
        }

        return back()->with('success', count($validated['payments']) > 1 ? 'Split payment recorded and receipts generated for confirmed parts.' : 'Payment recorded. A receipt was generated when confirmed.');
    }

    public function confirm(Request $request, string $payment, CurrentBusiness $currentBusiness, PaymentService $payments): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->payments()->whereIn('status', ['pending', 'under_review'])->findOrFail($payment);
        $payments->confirm($business, $item, $request->user());

        return back()->with('success', 'Payment confirmed and receipt generated.');
    }

    public function reject(Request $request, string $payment, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->payments()->whereIn('status', ['pending', 'under_review'])->findOrFail($payment);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $item->update(['status' => 'rejected', 'notes' => trim(($item->notes ? $item->notes."\n" : '').'Rejected: '.$validated['reason']), 'verified_by' => $request->user()->getKey(), 'verified_at' => now()]);
        app(AuditLogger::class)->log('payment.rejected', $business, $request->user(), $item, newValues: ['reason' => $validated['reason']]);

        return back()->with('success', 'Payment proof rejected. The order remains unpaid.');
    }

    public function proof(string $payment, CurrentBusiness $currentBusiness): StreamedResponse
    {
        $item = $currentBusiness->get()->payments()->whereNotNull('proof_path')->findOrFail($payment);
        abort_unless(Storage::disk('local')->exists($item->proof_path), 404);

        return Storage::disk('local')->download($item->proof_path);
    }
}
