<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use Carbon\CarbonInterface;

class CustomerStatementService
{
    public function build(Business $business, Customer $customer, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        abort_unless($customer->business_id === $business->getKey(), 404);
        $events = collect();

        $customer->invoices()->whereNotIn('status', ['draft', 'cancelled'])->get()->each(function ($invoice) use ($events) {
            $events->push([
                'date' => $invoice->issue_date,
                'type' => 'invoice',
                'reference' => $invoice->invoice_number,
                'description' => 'Invoice '.$invoice->invoice_number,
                'debit' => (float) $invoice->grand_total,
                'credit' => 0.0,
                'url' => route('invoices.show', $invoice),
            ]);
        });

        $customer->payments()->where('status', 'confirmed')->with('allocations.invoice')->get()->each(function ($payment) use ($events) {
            $events->push([
                'date' => $payment->payment_date ?? $payment->created_at,
                'type' => 'payment',
                'reference' => $payment->reference,
                'description' => 'Payment via '.str_replace('_', ' ', $payment->method),
                'debit' => 0.0,
                'credit' => (float) $payment->amount,
                'url' => $payment->receipt ? route('receipts.show', $payment->receipt) : null,
            ]);
        });

        $customer->payments()->whereIn('status', ['refunded', 'reversed'])->get()->each(function ($payment) use ($events) {
            $events->push([
                'date' => $payment->updated_at,
                'type' => 'refund',
                'reference' => $payment->reference,
                'description' => 'Refund or reversal',
                'debit' => (float) $payment->amount,
                'credit' => 0.0,
                'url' => null,
            ]);
        });

        $customer->creditTransactions()->get()->each(function ($credit) use ($events) {
            $events->push([
                'date' => $credit->created_at,
                'type' => $credit->type,
                'reference' => $credit->reference,
                'description' => $credit->notes ?: ($credit->type === 'credit' ? 'Account credit' : 'Credit adjustment'),
                'debit' => $credit->type === 'debit' ? (float) $credit->amount : 0.0,
                'credit' => $credit->type === 'credit' ? (float) $credit->amount : 0.0,
                'url' => null,
            ]);
        });

        $events = $events->sortBy(fn ($event) => sprintf('%s-%s', $event['date']->format('Y-m-d H:i:s'), $event['reference']))->values();
        $opening = (float) $customer->opening_balance;
        if ($from) {
            $opening += $events->filter(fn ($event) => $event['date']->lt($from))->sum(fn ($event) => $event['debit'] - $event['credit']);
        }

        $filtered = $events->filter(fn ($event) => (! $from || $event['date']->gte($from)) && (! $to || $event['date']->lte($to->copy()->endOfDay())));
        $running = $opening;
        $rows = $filtered->map(function ($event) use (&$running) {
            $running = round($running + $event['debit'] - $event['credit'], 2);

            return [...$event, 'date' => $event['date']->toDateString(), 'balance' => $running];
        })->values();

        return [
            'opening_balance' => round($opening, 2),
            'total_invoiced' => round($rows->sum('debit'), 2),
            'total_paid' => round($rows->sum('credit'), 2),
            'current_balance' => round($running, 2),
            'rows' => $rows,
        ];
    }
}
