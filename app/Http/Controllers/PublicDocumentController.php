<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Receipt;
use App\Services\CodeService;
use App\Services\InvoiceService;
use App\Services\PaystackService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicDocumentController extends Controller
{
    public function invoice(string $token, InvoiceService $invoices): Response
    {
        $invoice = Invoice::with(['business', 'customer', 'items', 'allocations.payment.receipt'])->where('public_token', $token)->firstOrFail();
        abort_if($invoice->business->status !== 'active' || in_array($invoice->status, ['draft', 'cancelled'], true), 404);
        $invoices->markViewed($invoice);

        return Inertia::render('Public/Invoice', [
            'invoice' => [
                ...$invoice->only(['invoice_number', 'issue_date', 'due_date', 'currency', 'subtotal', 'discount_total', 'tax_total', 'shipping_total', 'grand_total', 'paid_total', 'balance_total', 'status', 'notes', 'terms', 'payment_instructions']),
                'token' => $invoice->public_token,
                'customer_name' => $invoice->customer?->company_name ?: $invoice->customer?->name,
                'items' => $invoice->items->map->only(['item_name', 'description', 'quantity', 'unit_price', 'discount', 'tax', 'line_total']),
            ],
            'business' => $invoice->business->only(['name', 'email', 'phone', 'whatsapp', 'logo_path', 'bank_name', 'bank_account_name', 'bank_account_number', 'registered_name', 'cac_number', 'tin', 'cac_entity_type', 'cac_verified_at']),
            'receiptToken' => $invoice->allocations->sortByDesc('id')->first()?->payment?->receipt?->public_token,
        ]);
    }

    public function invoicePdf(string $token, CodeService $codes): SymfonyResponse
    {
        $invoice = Invoice::with(['business', 'customer', 'items'])->where('public_token', $token)->firstOrFail();
        abort_if($invoice->business->status !== 'active' || in_array($invoice->status, ['draft', 'cancelled'], true), 404);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'business' => $invoice->business,
            'qr' => $codes->qrDataUri(route('public.invoices.show', $invoice->public_token), 180),
        ])->setPaper('a4')->download($invoice->invoice_number.'.pdf');
    }

    public function pay(Request $request, string $token, PaystackService $paystack): RedirectResponse
    {
        $invoice = Invoice::with(['business', 'customer'])->where('public_token', $token)->firstOrFail();
        abort_if($invoice->business->status !== 'active' || (float) $invoice->balance_total <= 0, 404);
        $email = $request->validate(['email' => ['nullable', 'email', 'max:255']])['email'] ?? $invoice->customer?->email;
        if (! $email) {
            return back()->withErrors(['payment' => 'Enter an email address to continue to Paystack.']);
        }

        return redirect()->away($paystack->initialize($invoice, $email));
    }

    public function receipt(string $token): Response
    {
        $receipt = Receipt::with(['business', 'customer', 'payment.allocations.invoice'])->where('public_token', $token)->firstOrFail();
        abort_if($receipt->business->status !== 'active', 404);

        return Inertia::render('Public/Receipt', [
            'receipt' => [
                ...$receipt->only(['receipt_number', 'currency', 'amount', 'balance_after', 'issued_at']),
                'token' => $receipt->public_token,
                'customer_name' => $receipt->customer?->company_name ?: $receipt->customer?->name,
                'payment_method' => $receipt->payment->method,
                'payment_reference' => $receipt->payment->reference,
                'invoice_number' => $receipt->payment->allocations->first()?->invoice?->invoice_number,
            ],
            'business' => $receipt->business->only(['name', 'email', 'phone', 'logo_path']),
        ]);
    }

    public function receiptPdf(string $token, CodeService $codes): SymfonyResponse
    {
        $receipt = Receipt::with(['business', 'customer', 'payment.allocations.invoice'])->where('public_token', $token)->firstOrFail();
        abort_if($receipt->business->status !== 'active', 404);

        return Pdf::loadView('pdf.receipt', [
            'receipt' => $receipt,
            'business' => $receipt->business,
            'qr' => $codes->qrDataUri(route('public.receipts.show', $receipt->public_token), 180),
        ])->setPaper('a5')->download($receipt->receipt_number.'.pdf');
    }
}
