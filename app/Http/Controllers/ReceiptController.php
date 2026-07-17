<?php

namespace App\Http\Controllers;

use App\Mail\ReceiptMail;
use App\Services\AuditLogger;
use App\Services\CodeService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReceiptController extends Controller
{
    public function show(string $receipt, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $business = $currentBusiness->get();
        $item = $business->receipts()->with(['customer', 'payment.allocations.invoice', 'issuer'])->findOrFail($receipt);

        return Inertia::render('Receipts/Show', [
            'receipt' => $item,
            'business' => $business->only(['name', 'registered_name', 'email', 'phone', 'logo_path', 'cac_number', 'tin', 'cac_entity_type', 'cac_verified_at']),
            'publicUrl' => route('public.receipts.show', $item->public_token),
            'qrDataUri' => $codes->qrDataUri(route('public.receipts.show', $item->public_token)),
        ]);
    }

    public function pdf(string $receipt, CurrentBusiness $currentBusiness, CodeService $codes): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->receipts()->with(['customer', 'payment.allocations.invoice'])->findOrFail($receipt);

        return Pdf::loadView('pdf.receipt', [
            'receipt' => $item,
            'business' => $business,
            'qr' => $codes->qrDataUri(route('public.receipts.show', $item->public_token), 180),
        ])->setPaper('a5')->download($item->receipt_number.'.pdf');
    }

    public function email(Request $request, string $receipt, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->receipts()->with(['customer', 'payment.allocations.invoice'])->findOrFail($receipt);
        $email = $request->validate(['email' => ['nullable', 'email', 'max:255']])['email'] ?? $item->customer?->email;
        if (! $email) {
            return back()->with('error', 'Add a customer email address before sending this receipt.');
        }
        Mail::to($email)->send(new ReceiptMail($item));
        $auditLogger->log('receipt.emailed', $business, $request->user(), $item, newValues: ['email' => $email]);

        return back()->with('success', 'Receipt emailed to '.$email.'.');
    }

    public function whatsapp(Request $request, string $receipt, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->receipts()->with('customer')->findOrFail($receipt);
        $phone = preg_replace('/\D+/', '', $item->customer?->whatsapp ?: $item->customer?->phone ?: '');
        $message = "Your receipt {$item->receipt_number} for {$item->currency} ".number_format((float) $item->amount, 2).' is ready: '.route('public.receipts.show', $item->public_token);
        $auditLogger->log('receipt.shared_whatsapp', $business, $request->user(), $item);

        return Inertia::location('https://wa.me/'.$phone.'?text='.rawurlencode($message));
    }
}
