<?php

namespace App\Http\Controllers;

use App\Models\SupplierDocument;
use App\Services\AuditLogger;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $suppliers = $business->suppliers()->withCount(['purchaseOrders', 'bills'])->when($request->filled('search'), function ($query) use ($request) {
            $search = '%'.$request->string('search').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search)->orWhere('phone', 'like', $search)->orWhere('supply_description', 'like', $search));
        })->orderBy('name')->paginate(20)->withQueryString();

        return Inertia::render('Procurement/Suppliers/Index', ['suppliers' => $suppliers, 'filters' => $request->only('search'), 'currency' => $business->currency]);
    }

    public function create(): Response
    {
        return Inertia::render('Procurement/Suppliers/Form');
    }

    public function store(Request $request, CurrentBusiness $currentBusiness): JsonResponse|RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'], 'phone' => ['nullable', 'string', 'max:30'], 'supply_description' => ['nullable', 'string', 'max:180'],
            'company_name' => ['nullable', 'string', 'max:180'], 'email' => ['nullable', 'email', 'max:180'], 'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:120'], 'state' => ['nullable', 'string', 'max:120'], 'country' => ['nullable', 'string', 'size:2'],
            'tax_number' => ['nullable', 'string', 'max:80'], 'bank_name' => ['nullable', 'string', 'max:180'], 'bank_account_name' => ['nullable', 'string', 'max:180'],
            'bank_account_number' => ['nullable', 'string', 'max:40'], 'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $supplier = $business->suppliers()->create([...$validated, 'public_token' => Str::random(40), 'country' => $validated['country'] ?? $business->country, 'created_by' => $request->user()->getKey()]);
        app(AuditLogger::class)->log('supplier.created', $business, $request->user(), $supplier, newValues: $supplier->only(['name', 'phone', 'supply_description']));

        if ($request->expectsJson()) {
            return response()->json(['supplier' => $supplier], 201);
        }

        return redirect()->route('procurement.suppliers.show', $supplier->public_token)->with('success', 'Supplier saved.');
    }

    public function show(string $supplier, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->suppliers()->where('public_token', $supplier)->with(['notesList.creator:id,name', 'documents', 'products:id,name', 'verifications' => fn ($q) => $q->latest()])->firstOrFail();
        $activities = DB::table('procurement_activities')->where('business_id', $business->getKey())->where('supplier_id', $item->getKey())->latest()->limit(30)->get();
        $transactions = $item->transactions()->latest('transaction_date')->latest('id')->limit(50)->get();

        return Inertia::render('Procurement/Suppliers/Show', [
            'supplier' => $item, 'activities' => $activities, 'transactions' => $transactions,
            'purchaseOrders' => $item->purchaseOrders()->latest()->limit(10)->get(), 'bills' => $item->bills()->latest()->limit(10)->get(),
            'currency' => $business->currency,
        ]);
    }

    public function update(Request $request, string $supplier, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->suppliers()->where('public_token', $supplier)->firstOrFail();
        $validated = $request->validate(['name' => ['required', 'string', 'max:180'], 'phone' => ['nullable', 'string', 'max:30'], 'supply_description' => ['nullable', 'string', 'max:180'], 'company_name' => ['nullable', 'string', 'max:180'], 'email' => ['nullable', 'email', 'max:180'], 'address' => ['nullable', 'string', 'max:1000'], 'city' => ['nullable', 'string', 'max:120'], 'state' => ['nullable', 'string', 'max:120'], 'country' => ['nullable', 'string', 'size:2'], 'tax_number' => ['nullable', 'string', 'max:80'], 'bank_name' => ['nullable', 'string', 'max:180'], 'bank_account_name' => ['nullable', 'string', 'max:180'], 'bank_account_number' => ['nullable', 'string', 'max:40'], 'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $old = $item->only(array_keys($validated));
        $item->update($validated);
        app(AuditLogger::class)->log('supplier.updated', $business, $request->user(), $item, $old, $validated);

        return back()->with('success', 'Supplier details updated.');
    }

    public function note(Request $request, string $supplier, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->suppliers()->where('public_token', $supplier)->firstOrFail();
        $validated = $request->validate(['note' => ['required', 'string', 'max:3000']]);
        $item->notesList()->create(['business_id' => $business->getKey(), 'note' => $validated['note'], 'created_by' => $request->user()->getKey()]);

        return back()->with('success', 'Supplier note added.');
    }

    public function document(Request $request, string $supplier, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->suppliers()->where('public_token', $supplier)->firstOrFail();
        $validated = $request->validate(['document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'], 'name' => ['nullable', 'string', 'max:180']]);
        $file = $validated['document'];
        $path = $file->store("supplier-documents/{$business->getKey()}", 'local');
        $item->documents()->create(['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'name' => $validated['name'] ?: $file->getClientOriginalName(), 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->getKey()]);

        return back()->with('success', 'Supplier document uploaded.');
    }

    public function download(string $document, CurrentBusiness $currentBusiness, Request $request): StreamedResponse
    {
        $business = $currentBusiness->get();
        $file = SupplierDocument::where('business_id', $business->getKey())->where('public_token', $document)->firstOrFail();
        app(AuditLogger::class)->log('supplier.document_accessed', $business, $request->user(), $file);

        return Storage::disk('local')->download($file->path, $file->name);
    }

    public function statement(string $supplier, CurrentBusiness $currentBusiness): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->suppliers()->where('public_token', $supplier)->firstOrFail();
        $transactions = $item->transactions()->get();

        return Pdf::loadView('pdf.supplier-statement', compact('business', 'item', 'transactions'))->download('kobiza-supplier-statement-'.Str::slug($item->name).'-'.today()->format('Y-m-d').'.pdf');
    }
}
