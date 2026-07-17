<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ServicePoint;
use App\Models\StaffOrderAlert;
use App\Models\TableSession;
use App\Models\User;
use App\Models\WaiterRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HospitalityOrderService
{
    public function __construct(private readonly AuditLogger $auditLogger, private readonly SalesService $sales) {}

    public function attachOrder(Business $business, Order $order, ServicePoint $point, Customer $customer, string $paymentMethod): TableSession
    {
        return DB::transaction(function () use ($business, $order, $point, $customer, $paymentMethod) {
            $point = $business->servicePoints()->with('assignments')->where('status', '!=', 'inactive')->lockForUpdate()->findOrFail($point->getKey());
            $assignedUserId = $point->assignments->first()?->user_id;
            if (! $assignedUserId && $business->hospitalityProfile?->auto_assign_staff) {
                $activeStaff = $business->users()->wherePivot('status', 'active')->pluck('users.id');
                $assignedUserId = $activeStaff->sortBy(fn ($userId) => $business->tableSessions()->where('assigned_user_id', $userId)->where('status', 'open')->count())->first();
            }
            $session = $business->tableSessions()->where('service_point_id', $point->getKey())->where('status', 'open')->lockForUpdate()->first();
            if (! $session) {
                $session = $business->tableSessions()->create([
                    'location_id' => $point->location_id,
                    'service_point_id' => $point->getKey(),
                    'assigned_user_id' => $assignedUserId,
                    'public_token' => Str::random(40),
                    'guest_count' => 1,
                    'status' => 'open',
                    'opened_at' => now(),
                ]);
                $point->update(['status' => 'occupied']);
                $point->events()->create(['business_id' => $business->getKey(), 'table_session_id' => $session->getKey(), 'event_type' => 'session.opened', 'data' => ['assigned_user_id' => $assignedUserId]]);
            }
            $session->guests()->firstOrCreate(['customer_id' => $customer->getKey()], ['business_id' => $business->getKey(), 'name' => $customer->name, 'guest_token' => Str::random(40)]);
            $session->update(['guest_count' => max(1, $session->guests()->count())]);
            $order->update([
                'table_session_id' => $session->getKey(),
                'service_point_id' => $point->getKey(),
                'hospitality_status' => 'new',
                'reservation_expires_at' => $paymentMethod === 'pay_later' ? null : $order->reservation_expires_at,
            ]);
            $this->routeItems($business, $order);
            $this->alert($business, $order, $point, 'new_order', 'New table order', "{$order->order_number} from {$point->code} needs attention.", $assignedUserId);
            $point->events()->create(['business_id' => $business->getKey(), 'table_session_id' => $session->getKey(), 'event_type' => 'order.created', 'data' => ['order_id' => $order->getKey(), 'order_number' => $order->order_number]]);
            $this->refreshSession($session);

            return $session->fresh();
        });
    }

    public function transition(Business $business, Order $order, User $user, string $status): Order
    {
        $allowed = ['new', 'accepted', 'preparing', 'ready', 'served', 'awaiting_payment', 'paid', 'closed', 'cancelled'];
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'Choose a valid hospitality status.']);
        }
        if ($status === 'paid' && $order->payment_status !== 'paid') {
            throw ValidationException::withMessages(['status' => 'Confirm the order payment before marking it paid.']);
        }
        if ($status === 'closed' && $order->payment_status !== 'paid') {
            throw ValidationException::withMessages(['status' => 'Settle the order before closing it.']);
        }
        if ($status === 'cancelled') {
            $cancelled = $this->sales->transition($business, $order, $user, 'cancelled', 'Hospitality order cancelled.');
            $cancelled->update(['hospitality_status' => 'cancelled']);
            $cancelled->stationRoutes()->update(['status' => 'cancelled']);
            if ($cancelled->tableSession) {
                $this->refreshSession($cancelled->tableSession);
            }
            $this->auditLogger->log('hospitality.order_status_changed', $business, $user, $cancelled, ['hospitality_status' => $order->hospitality_status ?: 'new'], ['hospitality_status' => 'cancelled']);

            return $cancelled->fresh();
        }

        return DB::transaction(function () use ($business, $order, $user, $status) {
            $order = $business->orders()->with(['servicePoint', 'tableSession'])->lockForUpdate()->findOrFail($order->getKey());
            $previous = $order->hospitality_status ?: 'new';
            $coreStatus = match ($status) {
                'accepted' => 'confirmed', 'preparing' => 'processing', 'ready' => 'ready_for_pickup',
                'served' => 'delivered', 'closed' => 'completed', 'cancelled' => 'cancelled', default => $order->status,
            };
            $order->update(['hospitality_status' => $status, 'status' => $coreStatus]);
            $order->statusHistory()->create(['business_id' => $business->getKey(), 'status_type' => 'hospitality', 'previous_status' => $previous, 'new_status' => $status, 'note' => 'Hospitality order updated.', 'changed_by' => $user->getKey()]);
            if (in_array($status, ['preparing', 'ready'], true)) {
                $order->stationRoutes()->update(['status' => $status, $status === 'preparing' ? 'started_at' : 'ready_at' => now()]);
            }
            if ($order->servicePoint) {
                $order->servicePoint->events()->create(['business_id' => $business->getKey(), 'table_session_id' => $order->table_session_id, 'user_id' => $user->getKey(), 'event_type' => 'order.status', 'data' => ['order_id' => $order->getKey(), 'from' => $previous, 'to' => $status]]);
            }
            $this->auditLogger->log('hospitality.order_status_changed', $business, $user, $order, ['hospitality_status' => $previous], ['hospitality_status' => $status]);

            return $order->fresh();
        });
    }

    public function refreshSession(TableSession $session): void
    {
        $orders = $session->orders()->whereNotIn('status', ['cancelled', 'expired'])->get(['grand_total', 'paid_total']);
        $subtotal = (float) $orders->sum('grand_total');
        $paid = (float) $orders->sum('paid_total');
        $session->update(['subtotal' => $subtotal, 'paid_total' => $paid, 'balance_total' => max(0, $subtotal - $paid)]);
    }

    public function close(Business $business, TableSession $session, User $user): void
    {
        $session = $business->tableSessions()->with('servicePoint')->findOrFail($session->getKey());
        $this->refreshSession($session);
        if ((float) $session->fresh()->balance_total > 0.009) {
            throw ValidationException::withMessages(['session' => 'Record the outstanding payment before closing this table.']);
        }
        $session->orders()->where('hospitality_status', '!=', 'cancelled')->update(['hospitality_status' => 'closed', 'status' => 'completed']);
        $session->update(['status' => 'closed', 'closed_at' => now()]);
        $session->servicePoint->update(['status' => 'available']);
        $session->servicePoint->events()->create(['business_id' => $business->getKey(), 'table_session_id' => $session->getKey(), 'user_id' => $user->getKey(), 'event_type' => 'session.closed']);
        $this->auditLogger->log('hospitality.session_closed', $business, $user, $session, newValues: ['closed_at' => now()->toISOString()]);
    }

    public function request(Business $business, Order $order, string $type, ?string $note = null): WaiterRequest
    {
        $request = WaiterRequest::create(['business_id' => $business->getKey(), 'table_session_id' => $order->table_session_id, 'service_point_id' => $order->service_point_id, 'order_id' => $order->getKey(), 'request_type' => $type, 'status' => 'new', 'note' => $note]);
        $this->alert($business, $order, $order->servicePoint, 'waiter_request', $type === 'bill' ? 'Bill requested' : 'Waiter requested', "{$order->servicePoint->code} requested ".($type === 'bill' ? 'the bill.' : 'a waiter.'), $order->tableSession?->assigned_user_id);

        return $request;
    }

    private function routeItems(Business $business, Order $order): void
    {
        $general = $business->preparationStations()->where('status', 'active')->where('type', 'general')->first();
        $order->loadMissing('items.product.category');
        foreach ($order->items as $item) {
            $stationId = $item->product->preparation_station_id ?: $item->product->category?->preparation_station_id ?: $general?->getKey();
            if ($stationId) {
                $order->stationRoutes()->firstOrCreate(['order_item_id' => $item->getKey(), 'preparation_station_id' => $stationId], ['business_id' => $business->getKey(), 'status' => 'new', 'routed_at' => now()]);
            }
        }
    }

    private function alert(Business $business, Order $order, ServicePoint $point, string $type, string $title, string $message, ?int $assignedUserId = null): void
    {
        $userIds = $point->assignments()->pluck('user_id');
        $recipients = $userIds->when($assignedUserId, fn ($ids) => $ids->push($assignedUserId))->unique();
        $recipients = $recipients->isEmpty() ? collect([null]) : $recipients;
        foreach ($recipients as $userId) {
            StaffOrderAlert::create(['business_id' => $business->getKey(), 'user_id' => $userId, 'order_id' => $order->getKey(), 'service_point_id' => $point->getKey(), 'type' => $type, 'title' => $title, 'message' => $message, 'data' => ['order_number' => $order->order_number, 'service_point' => $point->code]]);
        }
    }
}
