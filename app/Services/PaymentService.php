<?php

namespace App\Services;

use App\Mail\ReceiptMail;
use App\Models\Business;
use App\Models\CacTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Cac\CacWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $auditLogger,
        private readonly OrderLifecycleService $orders,
        private readonly CacWorkflowService $cacWorkflow,
        private readonly MarketingAutomationService $marketing,
    ) {}

    public function record(Business $business, Invoice $invoice, ?User $user, array $data): Payment
    {
        abort_unless($invoice->business_id === $business->getKey(), 404);
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0 || $amount > (float) $invoice->fresh()->balance_total) {
            throw ValidationException::withMessages(['payments' => 'Payment must be greater than zero and cannot exceed the invoice balance.']);
        }

        return DB::transaction(function () use ($business, $invoice, $user, $data, $amount) {
            $payment = Payment::create([
                'business_id' => $business->getKey(),
                'customer_id' => $invoice->customer_id,
                'order_id' => $invoice->order_id,
                'public_token' => Str::random(40),
                'reference' => $this->numbers->next($business, 'payment', 'PAY'),
                'method' => $data['method'],
                'provider' => $data['provider'] ?? null,
                'gateway_reference' => $data['gateway_reference'] ?? null,
                'currency' => $business->currency,
                'amount' => $amount,
                'status' => $data['status'] ?? 'confirmed',
                'payment_date' => $data['payment_date'] ?? now(),
                'proof_path' => $data['proof_path'] ?? null,
                'notes' => $data['notes'] ?? null,
                'provider_payload' => $data['provider_payload'] ?? null,
                'recorded_by' => $user?->getKey(),
                'verified_by' => ($data['status'] ?? 'confirmed') === 'confirmed' ? $user?->getKey() : null,
                'verified_at' => ($data['status'] ?? 'confirmed') === 'confirmed' ? now() : null,
            ]);

            if ($payment->status === 'confirmed') {
                $this->allocateAndReceipt($business, $invoice, $payment, $user);
            } else {
                $payment->allocations()->create([
                    'business_id' => $business->getKey(),
                    'invoice_id' => $invoice->getKey(),
                    'amount' => $amount,
                ]);
            }

            $this->auditLogger->log('payment.recorded', $business, $user, $payment, newValues: ['reference' => $payment->reference, 'amount' => $amount, 'method' => $payment->method, 'status' => $payment->status]);

            return $payment->fresh(['allocations', 'receipt']);
        });
    }

    public function startGateway(Business $business, Invoice $invoice, string $gatewayReference): Payment
    {
        return $this->record($business, $invoice, null, [
            'amount' => $invoice->balance_total,
            'method' => 'paystack',
            'provider' => 'paystack',
            'gateway_reference' => $gatewayReference,
            'status' => 'pending',
            'payment_date' => now(),
        ]);
    }

    public function confirmGateway(Payment $payment, array $payload = []): Payment
    {
        if ($payment->status === 'confirmed') {
            return $payment->fresh(['receipt']);
        }

        return DB::transaction(function () use ($payment, $payload) {
            $payment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if ($payment->status === 'confirmed') {
                return $payment;
            }

            $cacTransaction = CacTransaction::where('payment_id', $payment->getKey())->lockForUpdate()->first();
            if ($cacTransaction) {
                $payment->update(['status' => 'confirmed', 'verified_at' => now(), 'provider_payload' => $payload]);
                $cacTransaction->update(['status' => 'paid']);
                $application = $cacTransaction->application()->lockForUpdate()->firstOrFail();
                $application->update(['paid_at' => now()]);
                $this->cacWorkflow->status($application, 'ready_to_submit', 'Payment confirmed. Review and submit the application.', null, 'payment');
                $payment->receipt()->firstOrCreate([], [
                    'business_id' => $payment->business_id, 'customer_id' => null, 'public_token' => Str::random(40),
                    'receipt_number' => $this->numbers->next($payment->business, 'receipt', 'RCT'), 'currency' => $payment->currency,
                    'amount' => $payment->amount, 'balance_after' => 0, 'issued_at' => now(),
                ]);
                $this->auditLogger->log('payment.gateway_confirmed', $payment->business, null, $payment, newValues: ['provider' => $payment->provider, 'gateway_reference' => $payment->gateway_reference, 'purpose' => 'cac_registration']);

                return $payment->fresh(['receipt']);
            }

            $invoice = $payment->allocations()->first()?->invoice;
            if (! $invoice) {
                $invoice = Invoice::where('business_id', $payment->business_id)
                    ->where('customer_id', $payment->customer_id)
                    ->where('balance_total', '>=', $payment->amount)
                    ->latest('id')->firstOrFail();
            }
            $payment->update(['status' => 'confirmed', 'verified_at' => now(), 'provider_payload' => $payload]);
            $this->allocateAndReceipt($payment->business, $invoice, $payment, null);
            $this->auditLogger->log('payment.gateway_confirmed', $payment->business, null, $payment, newValues: ['provider' => $payment->provider, 'gateway_reference' => $payment->gateway_reference]);

            return $payment->fresh(['receipt']);
        });
    }

    public function confirm(Business $business, Payment $payment, User $user): Payment
    {
        abort_unless($payment->business_id === $business->getKey(), 404);
        $confirmed = $this->confirmGateway($payment, $payment->provider_payload ?? []);
        $confirmed->update(['verified_by' => $user->getKey()]);
        $this->auditLogger->log('payment.manually_confirmed', $business, $user, $confirmed);

        return $confirmed;
    }

    private function allocateAndReceipt(Business $business, Invoice $invoice, Payment $payment, ?User $user): Receipt
    {
        $invoice = Invoice::where('business_id', $business->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
        $amount = (float) $payment->amount;
        if ($amount > (float) $invoice->balance_total) {
            throw ValidationException::withMessages(['payments' => 'Payment exceeds the remaining invoice balance.']);
        }

        $payment->allocations()->firstOrCreate(
            ['invoice_id' => $invoice->getKey()],
            ['business_id' => $business->getKey(), 'amount' => $amount],
        );
        $paid = round((float) $invoice->paid_total + $amount, 2);
        $balance = max(0, round((float) $invoice->grand_total - $paid, 2));
        $isPaid = $balance <= 0;
        $invoice->update([
            'paid_total' => $paid,
            'balance_total' => $balance,
            'status' => $isPaid ? 'paid' : 'partially_paid',
        ]);
        if ($isPaid) {
            $invoice->reminderSchedules()->whereIn('status', ['scheduled', 'paused'])->update(['status' => 'cancelled']);
        }

        if ($invoice->order) {
            $invoice->order->update([
                'paid_total' => $paid,
                'balance_total' => $balance,
                'payment_status' => $isPaid ? 'paid' : 'partially_paid',
            ]);
            $this->orders->confirmAfterPayment($invoice->order->fresh(), $user);
            if ($isPaid) {
                $this->marketing->orderPaid($business, $invoice->order->fresh());
            }
        }

        $receipt = $payment->receipt()->firstOrCreate([], [
            'business_id' => $business->getKey(),
            'customer_id' => $invoice->customer_id,
            'public_token' => Str::random(40),
            'receipt_number' => $this->numbers->next($business, 'receipt', 'RCT'),
            'currency' => $business->currency,
            'amount' => $amount,
            'balance_after' => $balance,
            'issued_at' => now(),
            'issued_by' => $user?->getKey(),
        ]);
        $this->invoices->activity($invoice, $business, $user, 'payment', "Payment {$payment->reference} confirmed and receipt {$receipt->receipt_number} generated.", ['payment_id' => $payment->getKey(), 'receipt_id' => $receipt->getKey()]);
        $this->auditLogger->log('receipt.generated', $business, $user, $receipt, newValues: ['receipt_number' => $receipt->receipt_number, 'amount' => $amount]);
        if ($invoice->order?->channel === 'store' && $invoice->customer?->email) {
            try {
                Mail::to($invoice->customer->email)->send(new ReceiptMail($receipt->loadMissing('business')));
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return $receipt;
    }
}
