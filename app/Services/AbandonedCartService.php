<?php

namespace App\Services;

use App\Models\AbandonedCartRecovery;
use App\Models\Business;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignEvent;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Messaging\MessagingProviderManager;
use Illuminate\Support\Str;

class AbandonedCartService
{
    public function __construct(
        private readonly MessagingProviderManager $providers,
        private readonly ConsentService $consents,
    ) {}

    public function capture(Business $business, Cart $cart, array $contact): Cart
    {
        abort_unless($cart->business_id === $business->getKey(), 404);
        $cart->update(['contact_name' => strip_tags($contact['name'] ?? ''), 'contact_email' => $contact['email'] ?? null, 'contact_phone' => $contact['phone'] ?? null, 'last_activity_at' => now()]);

        return $cart->fresh();
    }

    public function identify(Business $business, int $afterMinutes = 30): int
    {
        $count = 0;
        $business->carts()->where('status', 'active')->whereNull('marketing_closed_at')->where('last_activity_at', '<=', now()->subMinutes($afterMinutes))->where(fn ($q) => $q->whereNotNull('contact_email')->orWhereNotNull('contact_phone')->orWhereNotNull('customer_id'))->each(function (Cart $cart) use ($business, &$count) {
            $recovery = AbandonedCartRecovery::firstOrCreate(['business_id' => $business->getKey(), 'cart_id' => $cart->getKey()], ['customer_id' => $cart->customer_id, 'public_token' => Str::random(40), 'contact_email' => $cart->contact_email ?: $cart->customer?->email, 'contact_phone' => $cart->contact_phone ?: $cart->customer?->phone, 'status' => 'eligible', 'eligible_at' => now(), 'next_reminder_at' => now()->addHour()]);
            if ($recovery->wasRecentlyCreated) {
                $count++;
            }
        });

        return $count;
    }

    public function recover(Business $business, Order $order): void
    {
        if (! $order->cart_id) {
            return;
        }
        $recovery = AbandonedCartRecovery::where('business_id', $business->getKey())->where('cart_id', $order->cart_id)->whereIn('status', ['eligible', 'reminding'])->first();
        if (! $recovery) {
            return;
        }
        $recovery->update(['status' => 'recovered', 'order_id' => $order->getKey(), 'recovered_at' => now(), 'next_reminder_at' => null]);
        $recovery->reminders()->where('status', 'scheduled')->update(['status' => 'cancelled']);
    }

    public function close(Business $business, AbandonedCartRecovery $recovery): void
    {
        abort_unless($recovery->business_id === $business->getKey(), 404);
        $recovery->update(['status' => 'closed', 'closed_at' => now(), 'next_reminder_at' => null]);
        $recovery->reminders()->where('status', 'scheduled')->update(['status' => 'cancelled']);
    }

    public function processDue(Business $business): int
    {
        $sent = 0;
        AbandonedCartRecovery::with(['cart', 'customer'])
            ->where('business_id', $business->getKey())
            ->whereIn('status', ['eligible', 'reminding'])
            ->where('next_reminder_at', '<=', now())
            ->orderBy('id')
            ->each(function (AbandonedCartRecovery $recovery) use ($business, &$sent): void {
                if (! $recovery->cart || $recovery->cart->status !== 'active' || $recovery->cart->marketing_closed_at || $recovery->cart->expires_at?->isPast()) {
                    $this->close($business, $recovery);

                    return;
                }

                $customer = $recovery->customer ?: $this->customerFor($business, $recovery);
                $channel = $recovery->contact_email ? 'email' : 'sms';
                if (! $customer || ! $this->consents->allows($customer, 'promotional', $channel)) {
                    $recovery->update(['status' => 'opted_out', 'next_reminder_at' => null, 'closed_at' => now()]);

                    return;
                }

                $sequence = $recovery->reminders()->count() + 1;
                $scheduledAt = $recovery->next_reminder_at;
                $reminder = $recovery->reminders()->firstOrCreate(
                    ['channel' => $channel, 'scheduled_at' => $scheduledAt],
                    ['business_id' => $business->getKey(), 'status' => 'scheduled'],
                );
                if (! $reminder->wasRecentlyCreated && $reminder->status === 'sent') {
                    return;
                }

                $campaign = Campaign::create([
                    'business_id' => $business->getKey(),
                    'public_token' => Str::random(40),
                    'name' => "Abandoned cart {$recovery->getKey()} · reminder {$sequence}",
                    'purpose' => 'abandoned_cart',
                    'channel' => $channel,
                    'subject' => 'You left items in your cart',
                    'message' => 'Your cart is still waiting. Return to the store to complete your order.',
                    'attachment_type' => 'store',
                    'status' => 'sent',
                    'created_by' => $business->owner_user_id,
                    'sent_at' => now(),
                ]);
                $destination = $channel === 'email' ? $customer->email : $customer->phone;
                $delivery = CampaignDelivery::create([
                    'business_id' => $business->getKey(),
                    'campaign_id' => $campaign->getKey(),
                    'customer_id' => $customer->getKey(),
                    'public_token' => Str::random(40),
                    'channel' => $channel,
                    'destination_hash' => hash('sha256', Str::lower((string) $destination)),
                    'provider' => app()->environment('testing') ? 'mock' : $channel,
                    'status' => 'queued',
                ]);
                $result = $this->providers->for($channel)->send($delivery, $customer, [
                    'subject' => $campaign->subject,
                    'message' => $campaign->message,
                    'link' => route('public.campaign.click', $delivery->public_token),
                ]);
                $delivery->update(['provider' => $result['provider'], 'provider_reference' => $result['reference'] ?? null, 'status' => $result['status'], 'failure_message' => $result['message'] ?? null, 'sent_at' => in_array($result['status'], ['sent', 'delivered'], true) ? now() : null]);
                CampaignEvent::create(['business_id' => $business->getKey(), 'campaign_id' => $campaign->getKey(), 'campaign_delivery_id' => $delivery->getKey(), 'event_type' => $result['status'], 'data' => ['recovery_token' => $recovery->public_token], 'occurred_at' => now()]);
                $reminder->update(['provider_reference' => $result['reference'] ?? null, 'status' => $result['status'], 'sent_at' => in_array($result['status'], ['sent', 'delivered'], true) ? now() : null]);

                $nextOffsets = [24, 72];
                $next = $nextOffsets[$sequence - 1] ?? null;
                $recovery->update(['status' => $next ? 'reminding' : 'completed', 'next_reminder_at' => $next ? $recovery->eligible_at->copy()->addHours($next) : null]);
                if (in_array($result['status'], ['sent', 'delivered'], true)) {
                    $sent++;
                }
            });

        return $sent;
    }

    private function customerFor(Business $business, AbandonedCartRecovery $recovery): ?Customer
    {
        if (! $recovery->contact_email && ! $recovery->contact_phone) {
            return null;
        }

        $identity = $recovery->contact_email ? ['email' => Str::lower($recovery->contact_email)] : ['phone' => $recovery->contact_phone];

        return $business->customers()->firstOrCreate($identity, ['name' => $recovery->cart?->contact_name ?: 'Store customer', 'type' => 'individual', 'currency' => $business->currency, 'status' => 'active']);
    }
}
