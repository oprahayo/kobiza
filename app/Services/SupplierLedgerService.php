<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierLedgerService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createBill(Business $business, Supplier $supplier, User $user, array $data): SupplierBill
    {
        $this->assertSupplier($business, $supplier);
        if ($existing = SupplierBill::where('business_id', $business->getKey())->where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($business, $supplier, $user, $data) {
            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter a bill amount greater than zero.']);
            }
            $attachment = $data['attachment'] ?? null;
            $path = $attachment instanceof UploadedFile ? $attachment->store("supplier-bills/{$business->getKey()}", 'local') : null;
            $bill = SupplierBill::create([
                'business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(),
                'purchase_order_id' => $data['purchase_order_id'] ?? null, 'stock_receipt_id' => $data['stock_receipt_id'] ?? null,
                'public_token' => Str::random(40), 'bill_number' => $this->numbers->next($business, 'supplier_bill', 'BILL'),
                'idempotency_key' => $data['idempotency_key'], 'currency' => $business->currency,
                'amount' => $amount, 'paid_total' => 0, 'balance_total' => $amount,
                'bill_date' => $data['bill_date'] ?? today(), 'due_date' => $data['due_date'] ?? null,
                'status' => ($data['status'] ?? 'unpaid') === 'draft' ? 'draft' : 'unpaid',
                'attachment_path' => $path, 'notes' => $data['notes'] ?? null, 'created_by' => $user->getKey(),
            ]);
            $this->entry($business, $supplier, 'bill', $amount, 0, "Supplier bill {$bill->bill_number}", $user, $bill);
            $this->activity($business, $supplier, 'bill_created', $bill, "{$bill->bill_number} recorded for {$business->currency} ".number_format($amount, 2), $user);
            $this->auditLogger->log('supplier.bill_created', $business, $user, $bill, newValues: ['supplier_id' => $supplier->getKey(), 'amount' => $amount]);

            return $bill;
        });
    }

    public function recordPurchase(Business $business, Supplier $supplier, User $user, float $amount, Model $reference, string $description): SupplierTransaction
    {
        return $this->entry($business, $supplier, 'purchase', round($amount, 2), 0, $description, $user, $reference);
    }

    public function pay(Business $business, Supplier $supplier, User $user, array $data): SupplierPayment
    {
        $this->assertSupplier($business, $supplier);
        if ($existing = SupplierPayment::where('business_id', $business->getKey())->where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($business, $supplier, $user, $data) {
            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter a payment amount greater than zero.']);
            }
            $method = $data['method'];
            if ($method === 'supplier_credit' && (float) $supplier->credit_balance < $amount) {
                throw ValidationException::withMessages(['amount' => 'This supplier does not have enough available credit.']);
            }

            $allocations = collect($data['allocations'] ?? [])->filter(fn ($row) => (float) ($row['amount'] ?? 0) > 0);
            if ($allocations->isEmpty()) {
                $remaining = $amount;
                $allocations = $supplier->bills()->whereIn('status', ['unpaid', 'partial', 'overdue', 'disputed'])->orderBy('due_date')->get()->map(function ($bill) use (&$remaining) {
                    $value = min($remaining, (float) $bill->balance_total);
                    $remaining -= $value;

                    return ['supplier_bill_id' => $bill->getKey(), 'amount' => $value];
                })->filter(fn ($row) => $row['amount'] > 0);
            }

            $allocated = round((float) $allocations->sum(fn ($row) => (float) $row['amount']), 2);
            if ($allocated > $amount) {
                throw ValidationException::withMessages(['allocations' => 'Bill allocations cannot exceed the payment amount.']);
            }
            $payment = SupplierPayment::create([
                'business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'public_token' => Str::random(40),
                'payment_reference' => $this->numbers->next($business, 'supplier_payment', 'SPAY'), 'idempotency_key' => $data['idempotency_key'],
                'currency' => $business->currency, 'amount' => $amount, 'allocated_amount' => $allocated,
                'unapplied_amount' => $amount - $allocated, 'method' => $method, 'status' => 'confirmed',
                'payment_date' => $data['payment_date'] ?? today(), 'external_reference' => $data['external_reference'] ?? null,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->getKey(),
            ]);

            foreach ($allocations as $row) {
                $bill = SupplierBill::where('business_id', $business->getKey())->where('supplier_id', $supplier->getKey())->lockForUpdate()->findOrFail($row['supplier_bill_id']);
                $value = round((float) $row['amount'], 2);
                if ($value > (float) $bill->balance_total) {
                    throw ValidationException::withMessages(['allocations' => "The allocation for {$bill->bill_number} exceeds its balance."]);
                }
                $payment->allocations()->create(['business_id' => $business->getKey(), 'supplier_bill_id' => $bill->getKey(), 'amount' => $value]);
                $paid = round((float) $bill->paid_total + $value, 2);
                $balance = max(0, round((float) $bill->amount - $paid, 2));
                $bill->update(['paid_total' => $paid, 'balance_total' => $balance, 'status' => $balance <= 0 ? 'paid' : 'partial']);
            }

            if ($method === 'supplier_credit') {
                $supplier->decrement('credit_balance', $amount);
            } else {
                $this->entry($business, $supplier, $payment->unapplied_amount > 0 ? 'advance_payment' : 'payment', 0, $amount, "Supplier payment {$payment->payment_reference}", $user, $payment);
            }
            $this->activity($business, $supplier, 'payment_recorded', $payment, "{$payment->payment_reference} paid by ".str_replace('_', ' ', $method), $user);
            $this->auditLogger->log('supplier.payment_recorded', $business, $user, $payment, newValues: ['supplier_id' => $supplier->getKey(), 'amount' => $amount, 'method' => $method]);

            return $payment;
        });
    }

    public function credit(Business $business, Supplier $supplier, User $user, float $amount, Model $reference, string $description, bool $availableCredit): SupplierTransaction
    {
        if ($availableCredit) {
            $supplier->increment('credit_balance', $amount);
        }

        return $this->entry($business, $supplier, 'supplier_credit', 0, round($amount, 2), $description, $user, $reference);
    }

    public function entry(Business $business, Supplier $supplier, string $type, float $debit, float $credit, string $description, ?User $user, ?Model $reference = null): SupplierTransaction
    {
        $this->assertSupplier($business, $supplier);
        $balance = round((float) $supplier->fresh()->balance_cache + $debit - $credit, 2);
        $transaction = SupplierTransaction::create([
            'business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'transaction_type' => $type,
            'debit' => $debit, 'credit' => $credit, 'balance_after' => $balance,
            'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(),
            'transaction_date' => today(), 'description' => $description, 'created_by' => $user?->getKey(),
        ]);
        $supplier->update(['balance_cache' => $balance]);

        return $transaction;
    }

    public function refreshOverdue(Business $business): void
    {
        SupplierBill::where('business_id', $business->getKey())->whereIn('status', ['unpaid', 'partial'])->whereDate('due_date', '<', today())->update(['status' => 'overdue']);
    }

    private function activity(Business $business, Supplier $supplier, string $type, Model $subject, string $description, User $user): void
    {
        DB::table('procurement_activities')->insert(['business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'activity_type' => $type, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'description' => $description, 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assertSupplier(Business $business, Supplier $supplier): void
    {
        abort_unless($supplier->business_id === $business->getKey(), 404);
    }
}
