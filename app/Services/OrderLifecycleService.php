<?php

namespace App\Services;

use App\Models\Business;
use App\Models\MerchantNotification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderLifecycleService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function confirmAfterPayment(Order $order, ?User $user = null): Order
    {
        return DB::transaction(function () use ($order, $user) {
            $order = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $business = Business::findOrFail($order->business_id);

            if (! $order->stock_finalized_at) {
                $order->loadMissing('items.product', 'items.variant', 'location');
                foreach ($order->items as $item) {
                    $this->inventory->finaliseReservation($business, $item->product, $order->location, $item->variant, (float) $item->quantity, $user, $order);
                }
                $order->stock_finalized_at = now();
            }

            if (in_array($order->status, ['pending', 'awaiting_payment'], true)) {
                $previous = $order->status;
                $order->status = 'confirmed';
                $order->fulfilment_status = 'unfulfilled';
                $order->statusHistory()->create([
                    'business_id' => $business->getKey(), 'status_type' => 'order',
                    'previous_status' => $previous, 'new_status' => 'confirmed',
                    'note' => 'Payment confirmed. Stock finalised and order sent for fulfilment.',
                    'changed_by' => $user?->getKey(),
                ]);
            }
            if ($order->table_session_id) {
                $order->hospitality_status = $order->payment_status === 'paid' ? 'paid' : ($order->hospitality_status ?: 'accepted');
            }
            $order->save();

            if ($order->tableSession) {
                $orders = $order->tableSession->orders()->get(['grand_total', 'paid_total']);
                $subtotal = (float) $orders->sum('grand_total');
                $paid = (float) $orders->sum('paid_total');
                $order->tableSession->update(['subtotal' => $subtotal, 'paid_total' => $paid, 'balance_total' => max(0, $subtotal - $paid)]);
            }

            if (! MerchantNotification::where('business_id', $business->getKey())->where('type', 'order_confirmed')->where('data->order_id', $order->getKey())->exists()) {
                MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'order_confirmed', 'title' => 'Order confirmed', 'message' => "{$order->order_number} is paid and ready for fulfilment.", 'data' => ['order_id' => $order->getKey(), 'order_number' => $order->order_number]]);
            }
            $this->auditLogger->log('order.payment_confirmed', $business, $user, $order, newValues: ['status' => $order->status, 'stock_finalized_at' => $order->stock_finalized_at]);

            return $order->fresh();
        });
    }

    public function expireReservations(): int
    {
        $count = 0;
        Order::query()->whereIn('status', ['pending', 'awaiting_payment'])
            ->where('payment_status', 'unpaid')->whereNull('stock_finalized_at')
            ->whereNotNull('reservation_expires_at')->where('reservation_expires_at', '<=', now())
            ->chunkById(100, function ($orders) use (&$count) {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate, &$count) {
                        $order = Order::whereKey($candidate->getKey())->lockForUpdate()->first();
                        if (! $order || ! in_array($order->status, ['pending', 'awaiting_payment'], true) || $order->payment_status !== 'unpaid' || $order->stock_finalized_at) {
                            return;
                        }
                        $business = Business::findOrFail($order->business_id);
                        $order->loadMissing('items.product', 'items.variant', 'location');
                        foreach ($order->items as $item) {
                            $this->inventory->releaseReservation($business, $item->product, $order->location, $item->variant, (float) $item->quantity);
                        }
                        $order->update(['status' => 'expired', 'fulfilment_status' => 'cancelled']);
                        $order->statusHistory()->create(['business_id' => $business->getKey(), 'status_type' => 'order', 'previous_status' => 'pending', 'new_status' => 'expired', 'note' => 'Payment window expired and reserved stock was released.']);
                        MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'reservation_expired', 'title' => 'Reservation expired', 'message' => "{$order->order_number} expired and its stock was released.", 'data' => ['order_id' => $order->getKey()]]);
                        $this->auditLogger->log('order.reservation_expired', $business, null, $order);
                        $count++;
                    });
                }
            });

        return $count;
    }
}
