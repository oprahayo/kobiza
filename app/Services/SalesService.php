<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly DocumentNumberService $numbers,
        private readonly InventoryService $inventory,
        private readonly AuditLogger $auditLogger,
        private readonly PromotionService $promotions,
    ) {}

    public function createManualOrder(Business $business, ?User $user, array $data): Order
    {
        return DB::transaction(function () use ($business, $user, $data) {
            $location = $business->locations()->findOrFail($data['location_id']);
            $customer = filled($data['customer_id'] ?? null) ? $business->customers()->findOrFail($data['customer_id']) : null;
            $resolved = [];
            foreach ($data['items'] as $itemData) {
                $product = $business->products()->findOrFail($itemData['product_id']);
                $variant = filled($itemData['product_variant_id'] ?? null)
                    ? $product->variants()->findOrFail($itemData['product_variant_id'])
                    : null;
                if ($product->has_variations && ! $variant) {
                    throw ValidationException::withMessages(['items' => "Choose a variation for {$product->name}."]);
                }
                $resolved[] = compact('itemData', 'product', 'variant') + [
                    'quantity' => (float) $itemData['quantity'],
                    'unit_price' => (float) ($itemData['unit_price'] ?? $variant?->selling_price ?? $product->selling_price),
                    'category_id' => $product->category_id,
                    'product_id' => $product->getKey(),
                ];
            }
            $quote = $this->promotions->quote(
                $business,
                $customer,
                $location,
                in_array($data['channel'] ?? 'manual', ['manual', 'store', 'pos'], true) ? ($data['channel'] ?? 'manual') : 'manual',
                $resolved,
                (float) ($data['shipping_total'] ?? 0),
                $data['coupon_code'] ?? null,
                $data['promotion_attempt_token'] ?? null,
            );
            $cart = Cart::create([
                'business_id' => $business->getKey(),
                'location_id' => $data['location_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'channel' => in_array($data['channel'] ?? 'manual', ['manual', 'store', 'pos'], true) ? ($data['channel'] ?? 'manual') : 'manual',
                'currency' => $business->currency,
                'shipping_total' => $data['shipping_total'] ?? 0,
                'status' => 'active',
                'customer_note' => $data['customer_note'] ?? null,
                'internal_note' => $data['internal_note'] ?? null,
                'created_by' => $user?->getKey(),
            ]);
            $subtotal = $discount = $tax = 0;

            foreach ($resolved as $index => $resolvedItem) {
                ['itemData' => $itemData, 'product' => $product, 'variant' => $variant, 'unit_price' => $unitPrice] = $resolvedItem;
                $lineDiscount = round((float) ($itemData['discount'] ?? 0) + (float) ($quote['line_discounts'][$index] ?? 0), 2);
                $line = $this->pricing->line(
                    (float) $itemData['quantity'],
                    $unitPrice,
                    $lineDiscount,
                    (float) ($itemData['tax_rate'] ?? $product->tax_rate ?? 0),
                );
                $cart->items()->create([
                    'business_id' => $business->getKey(),
                    'product_id' => $product->getKey(),
                    'product_variant_id' => $variant?->getKey(),
                    'item_name' => $product->name.($variant ? ' · '.$variant->name : ''),
                    'description' => $itemData['description'] ?? null,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $unitPrice,
                    'cost_price' => $variant?->cost_price ?? $product->cost_price,
                    'discount' => $line['discount'],
                    'tax_rate' => $itemData['tax_rate'] ?? $product->tax_rate ?? 0,
                    'tax' => $line['tax'],
                    'line_total' => $line['total'],
                ]);
                $subtotal += $line['gross'];
                $discount += $line['discount'];
                $tax += $line['tax'];
            }

            $shipping = (float) ($data['shipping_total'] ?? 0);
            $discount += (float) $quote['shipping_discount'];
            $grandTotal = round($subtotal - $discount + $tax + $shipping, 2);
            $cart->update([
                'subtotal' => $subtotal,
                'discount_total' => $discount,
                'tax_total' => $tax,
                'shipping_total' => $shipping,
                'grand_total' => $grandTotal,
            ]);

            return $this->convertCart(
                $business,
                $cart,
                $user,
                $data['client_reference'] ?? null,
                (int) ($data['reservation_minutes'] ?? 30),
                $data['payment_method'] ?? null,
                $quote,
                $data['marketing_token'] ?? null,
                $data['referral_code'] ?? null,
            );
        });
    }

    public function transition(Business $business, Order $order, User $user, string $status, ?string $note = null): Order
    {
        $allowed = ['confirmed', 'processing', 'ready_for_pickup', 'shipped', 'delivered', 'completed', 'cancelled'];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'Choose a valid order status.']);
        }

        return DB::transaction(function () use ($business, $order, $user, $status, $note) {
            $order = Order::where('business_id', $business->getKey())->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (in_array($order->status, ['cancelled', 'completed'], true)) {
                throw ValidationException::withMessages(['status' => 'A completed or cancelled order cannot be changed.']);
            }

            $previous = $order->status;

            if ($status === 'cancelled') {
                if ($order->stock_finalized_at || $order->payment_status !== 'unpaid') {
                    throw ValidationException::withMessages(['status' => 'A paid or stock-finalised order must be refunded before it can be cancelled.']);
                }
                $order->loadMissing('items.product', 'items.variant', 'location');
                foreach ($order->items as $item) {
                    $this->inventory->releaseReservation($business, $item->product, $order->location, $item->variant, (float) $item->quantity);
                }
                $order->fulfilment_status = 'cancelled';
            }

            if ($status === 'ready_for_pickup') {
                $order->fulfilment_status = 'ready_for_pickup';
            } elseif ($status === 'shipped') {
                $order->fulfilment_status = 'shipped';
            } elseif ($status === 'delivered') {
                $order->fulfilment_status = 'delivered';
            } elseif ($status === 'completed') {
                $order->fulfilment_status = 'fulfilled';
            }

            $order->status = $status;
            $order->save();
            $order->statusHistory()->create([
                'business_id' => $business->getKey(),
                'status_type' => 'order',
                'previous_status' => $previous,
                'new_status' => $status,
                'note' => $note,
                'changed_by' => $user->getKey(),
            ]);
            $this->auditLogger->log('order.status_changed', $business, $user, $order, ['status' => $previous], ['status' => $status, 'note' => $note]);

            return $order->fresh();
        });
    }

    private function convertCart(Business $business, Cart $cart, ?User $user, ?string $clientReference = null, int $reservationMinutes = 30, ?string $paymentMethod = null, array $promotionQuote = [], ?string $marketingToken = null, ?string $referralCode = null): Order
    {
        $cart->load('items.product', 'items.variant', 'location');
        $order = Order::create([
            'business_id' => $business->getKey(),
            'location_id' => $cart->location_id,
            'customer_id' => $cart->customer_id,
            'cart_id' => $cart->getKey(),
            'coupon_id' => $promotionQuote['coupon_id'] ?? null,
            'order_number' => $this->numbers->next($business, 'order', 'ORD'),
            'client_reference' => $clientReference,
            'public_token' => Str::random(40),
            'channel' => $cart->channel,
            'currency' => $cart->currency,
            'subtotal' => $cart->subtotal,
            'discount_total' => $cart->discount_total,
            'tax_total' => $cart->tax_total,
            'shipping_total' => $cart->shipping_total,
            'grand_total' => $cart->grand_total,
            'paid_total' => 0,
            'balance_total' => $cart->grand_total,
            'payment_status' => 'unpaid',
            'payment_method' => $paymentMethod,
            'promotion_snapshot' => $promotionQuote['applied'] ?? [],
            'marketing_token' => $marketingToken,
            'referral_code' => $referralCode,
            'fulfilment_status' => 'unfulfilled',
            'status' => 'pending',
            'customer_note' => $cart->customer_note,
            'internal_note' => $cart->internal_note,
            'reservation_expires_at' => now()->addMinutes(max(5, min(1440, $reservationMinutes))),
            'created_by' => $user?->getKey(),
        ]);

        foreach ($cart->items as $item) {
            $this->inventory->reserve($business, $item->product, $cart->location, $item->variant, (float) $item->quantity);
            $order->items()->create([
                ...$item->only(['business_id', 'product_id', 'product_variant_id', 'item_name', 'description', 'quantity', 'unit_price', 'cost_price', 'discount', 'tax_rate', 'tax', 'line_total']),
                'business_id' => $business->getKey(),
            ]);
        }

        $cart->update(['status' => 'converted']);
        $order->statusHistory()->create([
            'business_id' => $business->getKey(),
            'status_type' => 'order',
            'new_status' => 'pending',
            'note' => 'Order created from '.$cart->channel.' cart.',
            'changed_by' => $user?->getKey(),
        ]);
        $this->auditLogger->log('order.created', $business, $user, $order, newValues: ['order_number' => $order->order_number, 'grand_total' => $order->grand_total, 'channel' => $order->channel]);
        if ($promotionQuote['applied'] ?? []) {
            $this->promotions->finalise($business, $order, $order->customer, $promotionQuote);
        }

        return $order;
    }
}
