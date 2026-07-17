<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaystackService
{
    public function __construct(private readonly PaymentService $payments) {}

    public function initialize(Invoice $invoice, string $email): string
    {
        $secret = config('services.paystack.secret_key');
        if (! $secret) {
            throw ValidationException::withMessages(['payment' => 'Paystack has not been configured for this environment.']);
        }

        $reference = 'KBZ-'.Str::upper(Str::random(24));
        $payment = $invoice->order?->payments()
            ->where('method', 'paystack')->where('status', 'pending')->whereNull('gateway_reference')->first();
        if ($payment) {
            $payment->update(['provider' => 'paystack', 'gateway_reference' => $reference]);
        } else {
            $payment = $this->payments->startGateway($invoice->business, $invoice, $reference);
        }
        $response = Http::withToken($secret)->acceptJson()->post('https://api.paystack.co/transaction/initialize', [
            'email' => $email,
            'amount' => (int) round((float) $invoice->balance_total * 100),
            'currency' => $invoice->currency,
            'reference' => $reference,
            'callback_url' => route('public.invoices.show', $invoice->public_token),
            'metadata' => ['invoice_token' => $invoice->public_token, 'payment_token' => $payment->public_token],
        ]);

        if (! $response->successful() || ! $response->json('status')) {
            $payment->update(['status' => 'failed', 'provider_payload' => $response->json()]);
            throw ValidationException::withMessages(['payment' => 'Paystack could not start this payment. Please try again.']);
        }

        return (string) $response->json('data.authorization_url');
    }
}
