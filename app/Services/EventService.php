<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\EventCheckin;
use App\Models\EventReservation;
use App\Models\EventTicket;
use App\Models\EventTicketType;
use App\Models\MarketingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $auditLogger,
        private readonly SalesService $sales,
        private readonly InvoiceService $invoices,
    ) {}

    public function reserve(Business $business, MarketingEvent $event, EventTicketType $type, array $data): EventReservation
    {
        abort_unless($event->business_id === $business->getKey() && $type->marketing_event_id === $event->getKey(), 404);
        $now = now($event->location?->timezone ?: $business->timezone);
        if ($event->status !== 'published' || $event->sales_start_at && $now->lt($event->sales_start_at) || $event->sales_end_at && $now->gt($event->sales_end_at)) {
            throw ValidationException::withMessages(['tickets' => 'Ticket sales are not available.']);
        }
        $quantity = max(1, (int) $data['quantity']);

        return DB::transaction(function () use ($business, $event, $type, $data, $quantity) {
            $type = EventTicketType::where('business_id', $business->getKey())->lockForUpdate()->findOrFail($type->getKey());
            if ($type->capacity !== null && $type->sold_count + $quantity > $type->capacity) {
                throw ValidationException::withMessages(['quantity' => 'Not enough tickets remain.']);
            }
            $eventSold = $event->tickets()->count();
            if ($event->capacity !== null && $eventSold + $quantity > $event->capacity) {
                throw ValidationException::withMessages(['quantity' => 'Event capacity has been reached.']);
            }
            $total = round((float) $type->price * $quantity, 2);
            $paid = min($total, round((float) ($data['paid_total'] ?? 0), 2));
            $customer = $this->customer($business, $data);
            $order = filled($data['order_id'] ?? null)
                ? $business->orders()->findOrFail($data['order_id'])
                : null;
            if (! $order && $total > 0) {
                $product = $this->ticketProduct($business, $event, $type);
                $amountDuePerTicket = (float) $type->deposit > 0 ? (float) $type->deposit : (float) $type->price;
                $order = $this->sales->createManualOrder($business, null, [
                    'customer_id' => $customer->getKey(),
                    'location_id' => $event->location_id ?: $business->locations()->where('status', 'active')->value('id'),
                    'channel' => 'store',
                    'payment_method' => 'payment_link',
                    'internal_note' => 'Event ticket payment for '.$event->name,
                    'items' => [['product_id' => $product->getKey(), 'quantity' => $quantity, 'unit_price' => $amountDuePerTicket, 'description' => $type->name]],
                ]);
                $this->invoices->createFromOrder($business, $order);
            }
            $paid = max($paid, min($total, (float) ($order?->paid_total ?? 0)));
            $requiredDeposit = (float) $type->deposit > 0
                ? ($order ? min($total, (float) $order->grand_total) : min($total, (float) $type->deposit * $quantity))
                : 0;
            $reservation = EventReservation::create(['business_id' => $business->getKey(), 'marketing_event_id' => $event->getKey(), 'event_ticket_type_id' => $type->getKey(), 'customer_id' => $customer->getKey(), 'service_point_id' => $data['service_point_id'] ?? null, 'order_id' => $order?->getKey(), 'public_token' => Str::random(40), 'reference' => $this->numbers->next($business, 'event_reservation', 'EVR'), 'name' => strip_tags($data['name']), 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'quantity' => $quantity, 'total' => $total, 'paid_total' => $paid, 'status' => $paid >= $requiredDeposit ? 'confirmed' : 'awaiting_deposit']);
            if ($reservation->status === 'confirmed') {
                $this->issueTickets($business, $reservation, $type);
            }

            return $reservation->fresh(['tickets', 'order.invoice']);
        });
    }

    public function confirmPaidOrder(Business $business, Order $order): ?EventReservation
    {
        return DB::transaction(function () use ($business, $order) {
            $reservation = EventReservation::where('business_id', $business->getKey())->where('order_id', $order->getKey())->lockForUpdate()->first();
            if (! $reservation) {
                return null;
            }

            $reservation->load('ticketType');
            $reservation->update(['paid_total' => min((float) $reservation->total, (float) $order->paid_total)]);
            $requiredDeposit = (float) $reservation->ticketType->deposit > 0
                ? min((float) $reservation->total, (float) $order->grand_total)
                : 0;
            if ($reservation->status === 'awaiting_deposit' && (float) $reservation->paid_total >= $requiredDeposit) {
                $reservation->update(['status' => 'confirmed']);
                $this->issueTickets($business, $reservation, $reservation->ticketType);
            }

            return $reservation->fresh(['tickets', 'order.invoice']);
        });
    }

    public function checkIn(Business $business, User $user, string $code, string $source, string $idempotencyKey, ?int $locationId = null): array
    {
        return DB::transaction(function () use ($business, $user, $code, $source, $idempotencyKey, $locationId) {
            if ($existing = EventCheckin::where('business_id', $business->getKey())->where('idempotency_key', $idempotencyKey)->first()) {
                return ['result' => $existing->result, 'ticket' => EventTicket::find($existing->event_ticket_id)];
            }
            $ticket = EventTicket::where('business_id', $business->getKey())->where(fn ($q) => $q->where('public_token', $code)->orWhere('ticket_number', $code))->lockForUpdate()->firstOrFail();
            $ticket->load('event');
            $result = 'accepted';
            if ($ticket->status !== 'valid') {
                $result = 'invalid';
            } elseif ($ticket->check_in_count > 0 && ! $ticket->event->allows_reentry) {
                $result = 'already_used';
            }
            EventCheckin::create(['business_id' => $business->getKey(), 'event_ticket_id' => $ticket->getKey(), 'location_id' => $locationId, 'idempotency_key' => $idempotencyKey, 'scan_source' => $source, 'result' => $result, 'checked_in_by' => $user->getKey(), 'checked_in_at' => now()]);
            if ($result === 'accepted') {
                $ticket->update(['check_in_count' => $ticket->check_in_count + 1, 'last_checked_in_at' => now()]);
            }
            $this->auditLogger->log('event.ticket_checked_in', $business, $user, $ticket, newValues: ['result' => $result, 'source' => $source]);

            return ['result' => $result, 'ticket' => $ticket->fresh('event')];
        });
    }

    private function customer(Business $business, array $data): Customer
    {
        if (filled($data['customer_id'] ?? null)) {
            return $business->customers()->findOrFail($data['customer_id']);
        }

        $identity = filled($data['email'] ?? null) ? ['email' => Str::lower($data['email'])] : ['phone' => $data['phone']];

        return $business->customers()->firstOrCreate($identity, ['name' => strip_tags($data['name']), 'phone' => $data['phone'] ?? null, 'email' => filled($data['email'] ?? null) ? Str::lower($data['email']) : null, 'type' => 'individual', 'currency' => $business->currency, 'status' => 'active']);
    }

    private function ticketProduct(Business $business, MarketingEvent $event, EventTicketType $type): Product
    {
        if ($type->product_id) {
            return $business->products()->findOrFail($type->product_id);
        }

        $product = Product::create([
            'business_id' => $business->getKey(),
            'type' => 'service',
            'inventory_type' => 'service',
            'name' => $event->name.' · '.$type->name,
            'slug' => 'event-ticket-'.$event->getKey().'-'.$type->getKey(),
            'public_token' => Str::random(40),
            'short_description' => 'Event ticket issued through Kobiza.',
            'selling_price' => $type->price,
            'sku' => 'EVT-'.$event->getKey().'-'.$type->getKey(),
            'barcode_type' => 'code128',
            'track_inventory' => false,
            'allow_out_of_stock' => true,
            'store_visible' => false,
            'has_variations' => false,
            'status' => 'active',
            'created_by' => $business->owner_user_id,
        ]);
        $type->update(['product_id' => $product->getKey()]);

        return $product;
    }

    private function issueTickets(Business $business, EventReservation $reservation, EventTicketType $type): void
    {
        if ($reservation->tickets()->exists()) {
            return;
        }

        for ($i = 0; $i < (int) $reservation->quantity; $i++) {
            EventTicket::create(['business_id' => $business->getKey(), 'marketing_event_id' => $reservation->marketing_event_id, 'event_reservation_id' => $reservation->getKey(), 'event_ticket_type_id' => $type->getKey(), 'public_token' => Str::random(40), 'ticket_number' => $this->numbers->next($business, 'event_ticket', 'TKT'), 'status' => 'valid']);
        }
        $type->increment('sold_count', $reservation->quantity);
    }
}
