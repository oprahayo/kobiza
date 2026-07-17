<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(Business $business, ?User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($business, $user, $data) {
            $totals = ['subtotal' => 0.0, 'discount' => 0.0, 'tax' => 0.0];
            $preparedItems = [];

            foreach ($data['items'] as $itemData) {
                $product = $business->products()->findOrFail($itemData['product_id']);
                $variant = filled($itemData['product_variant_id'] ?? null)
                    ? $product->variants()->findOrFail($itemData['product_variant_id'])
                    : null;

                if ($product->has_variations && ! $variant) {
                    throw ValidationException::withMessages(['items' => "Choose a variation for {$product->name}."]);
                }

                $unitPrice = (float) ($itemData['unit_price'] ?? $variant?->selling_price ?? $product->selling_price);
                $line = $this->pricing->line(
                    (float) $itemData['quantity'],
                    $unitPrice,
                    (float) ($itemData['discount'] ?? 0),
                    (float) ($itemData['tax_rate'] ?? $product->tax_rate ?? 0),
                );
                $preparedItems[] = [
                    'business_id' => $business->getKey(),
                    'product_id' => $product->getKey(),
                    'product_variant_id' => $variant?->getKey(),
                    'item_name' => $product->name.($variant ? ' · '.$variant->name : ''),
                    'description' => $itemData['description'] ?? null,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $unitPrice,
                    'discount' => $line['discount'],
                    'tax_rate' => $itemData['tax_rate'] ?? $product->tax_rate ?? 0,
                    'tax' => $line['tax'],
                    'line_total' => $line['total'],
                ];
                $totals['subtotal'] += $line['gross'];
                $totals['discount'] += $line['discount'];
                $totals['tax'] += $line['tax'];
            }

            $shipping = (float) ($data['shipping_total'] ?? 0);
            $total = round($totals['subtotal'] - $totals['discount'] + $totals['tax'] + $shipping, 2);
            $status = ($data['save_as_draft'] ?? false) ? 'draft' : 'sent';
            $invoice = Invoice::create([
                'business_id' => $business->getKey(),
                'location_id' => $data['location_id'],
                'customer_id' => $data['customer_id'],
                'order_id' => $data['order_id'] ?? null,
                'public_token' => Str::random(40),
                'invoice_number' => $this->numbers->next($business, 'invoice', 'INV'),
                'issue_date' => $data['issue_date'] ?? today(),
                'due_date' => $data['due_date'] ?? null,
                'currency' => $business->currency,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount'],
                'tax_total' => $totals['tax'],
                'shipping_total' => $shipping,
                'grand_total' => $total,
                'paid_total' => 0,
                'balance_total' => $total,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? null,
                'payment_instructions' => $data['payment_instructions'] ?? $business->payment_instructions,
                'sent_at' => $status === 'sent' ? now() : null,
                'created_by' => $user?->getKey(),
            ]);
            $invoice->items()->createMany($preparedItems);
            $this->activity($invoice, $business, $user, 'created', $status === 'draft' ? 'Invoice saved as a draft.' : 'Invoice created and ready to send.');
            $this->auditLogger->log('invoice.created', $business, $user, $invoice, newValues: ['invoice_number' => $invoice->invoice_number, 'total' => $total, 'status' => $status]);

            return $invoice->fresh(['items', 'customer', 'business']);
        });
    }

    public function createFromOrder(Business $business, Order $order, ?User $user = null): Invoice
    {
        abort_unless($order->business_id === $business->getKey(), 404);

        if ($existing = $business->invoices()->where('order_id', $order->getKey())->first()) {
            return $existing;
        }

        $order->loadMissing('items');

        return $this->create($business, $user, [
            'location_id' => $order->location_id,
            'customer_id' => $order->customer_id,
            'order_id' => $order->getKey(),
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(7)->toDateString(),
            'shipping_total' => $order->shipping_total,
            'save_as_draft' => false,
            'items' => $order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'tax_rate' => $item->tax_rate,
                'description' => $item->description,
            ])->all(),
        ]);
    }

    public function markSent(Invoice $invoice, Business $business, ?User $user, string $channel): void
    {
        abort_unless($invoice->business_id === $business->getKey(), 404);
        $invoice->update(['status' => $invoice->status === 'draft' ? 'sent' : $invoice->status, 'sent_at' => now()]);
        $this->activity($invoice, $business, $user, $channel, 'Invoice sent by '.str_replace('_', ' ', $channel).'.');
        $this->auditLogger->log('invoice.sent', $business, $user, $invoice, newValues: ['channel' => $channel]);
    }

    public function markViewed(Invoice $invoice): void
    {
        if (! $invoice->viewed_at) {
            $invoice->update(['viewed_at' => now(), 'status' => $invoice->status === 'sent' ? 'viewed' : $invoice->status]);
            $this->activity($invoice, $invoice->business, null, 'viewed', 'Customer opened the public invoice.');
        }
    }

    public function activity(Invoice $invoice, Business $business, ?User $user, string $type, string $description, array $metadata = []): void
    {
        $invoice->activities()->create([
            'business_id' => $business->getKey(),
            'type' => $type,
            'description' => $description,
            'metadata' => $metadata ?: null,
            'created_by' => $user?->getKey(),
        ]);
    }
}
