<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\SupplierLedgerService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierBillController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness, SupplierLedgerService $ledger): Response
    {
        $business = $currentBusiness->get();
        $ledger->refreshOverdue($business);
        $bills = $business->supplierBills()->with('supplier:id,name')->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->integer('supplier')))->latest()->paginate(20)->withQueryString();

        return Inertia::render('Procurement/Bills/Index', ['bills' => $bills, 'suppliers' => $business->suppliers()->where('status', 'active')->orderBy('name')->get(['id', 'name']), 'filters' => $request->only(['status', 'supplier']), 'currency' => $business->currency]);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, SupplierLedgerService $ledger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())], 'amount' => ['required', 'numeric', 'gt:0'], 'due_date' => ['nullable', 'date'], 'bill_date' => ['nullable', 'date'], 'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'], 'notes' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'string', 'max:80']]);
        $supplier = $business->suppliers()->findOrFail($validated['supplier_id']);
        $bill = $ledger->createBill($business, $supplier, $request->user(), $validated);

        return redirect()->route('procurement.bills.show', $bill->public_token)->with('success', 'Supplier bill saved.');
    }

    public function show(string $bill, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->supplierBills()->where('public_token', $bill)->with(['supplier', 'purchaseOrder:id,public_token,purchase_order_number', 'stockReceipt:id,public_token,receipt_number', 'allocations.payment'])->firstOrFail();

        return Inertia::render('Procurement/Bills/Show', ['bill' => $item, 'currency' => $business->currency]);
    }

    public function attachment(Request $request, string $bill, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): StreamedResponse
    {
        $business = $currentBusiness->get();
        $item = $business->supplierBills()->where('public_token', $bill)->whereNotNull('attachment_path')->firstOrFail();
        $auditLogger->log('supplier.bill_attachment_accessed', $business, $request->user(), $item);

        return Storage::disk('local')->download($item->attachment_path, $item->bill_number.'-attachment.'.pathinfo($item->attachment_path, PATHINFO_EXTENSION));
    }

    public function pay(Request $request, string $bill, CurrentBusiness $currentBusiness, SupplierLedgerService $ledger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->supplierBills()->where('public_token', $bill)->firstOrFail();
        $validated = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos', 'cheque', 'supplier_credit', 'other'])], 'payment_date' => ['nullable', 'date'], 'external_reference' => ['nullable', 'string', 'max:160'], 'notes' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'string', 'max:80']]);
        $payment = $ledger->pay($business, $item->supplier, $request->user(), [...$validated, 'allocations' => [['supplier_bill_id' => $item->getKey(), 'amount' => $validated['amount']]]]);

        return back()->with('success', "Payment {$payment->payment_reference} recorded.");
    }

    public function payMultiple(Request $request, CurrentBusiness $currentBusiness, SupplierLedgerService $ledger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())], 'amount' => ['required', 'numeric', 'gt:0'], 'method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos', 'cheque', 'supplier_credit', 'other'])], 'payment_date' => ['nullable', 'date'], 'external_reference' => ['nullable', 'string', 'max:160'], 'notes' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'string', 'max:80'], 'allocations' => ['nullable', 'array'], 'allocations.*.supplier_bill_id' => ['required', Rule::exists('supplier_bills', 'id')->where('business_id', $business->getKey())], 'allocations.*.amount' => ['required', 'numeric', 'gt:0']]);
        $supplier = $business->suppliers()->findOrFail($validated['supplier_id']);
        $payment = $ledger->pay($business, $supplier, $request->user(), $validated);

        return redirect()->route('procurement.suppliers.show', $supplier->public_token)->with('success', "Payment {$payment->payment_reference} recorded.");
    }

    public function dispute(Request $request, string $bill, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->supplierBills()->where('public_token', $bill)->firstOrFail();
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $item->update(['is_disputed' => true, 'dispute_reason' => $validated['reason'], 'status' => 'disputed']);
        $auditLogger->log('supplier.bill_disputed', $business, $request->user(), $item, newValues: ['reason' => $validated['reason']]);

        return back()->with('success', 'Bill marked as disputed.');
    }
}
