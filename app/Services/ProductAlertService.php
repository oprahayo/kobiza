<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignEvent;
use App\Models\ProductAlertRequest;
use App\Services\Messaging\MessagingProviderManager;
use Illuminate\Support\Str;

class ProductAlertService
{
    public function __construct(private readonly MessagingProviderManager $providers) {}

    public function process(Business $business): int
    {
        $sent = 0;
        ProductAlertRequest::where('business_id', $business->getKey())->where('status', 'waiting')->with(['product', 'variant'])->get()->each(function ($request) use ($business, &$sent) {
            $price = (float) ($request->variant?->selling_price ?: $request->product->selling_price);
            $available = $request->product->inventoryBalances()->when($request->product_variant_id, fn ($q) => $q->where('product_variant_id', $request->product_variant_id), fn ($q) => $q->whereNull('product_variant_id'))->sum('quantity');
            $eligible = $request->alert_type === 'restock' ? $available > 0 : $request->target_price !== null && $price <= (float) $request->target_price;
            if (! $eligible) {
                return;
            }
            $channel = $request->email ? 'email' : 'sms';
            $campaign = Campaign::firstOrCreate(['business_id' => $business->getKey(), 'purpose' => 'product_alert', 'attachment_type' => 'product', 'attachment_token' => $request->product->public_token], ['public_token' => Str::random(40), 'name' => 'Product alerts · '.$request->product->name, 'channel' => $channel, 'message' => $request->product->name.' is now available.', 'status' => 'sent', 'created_by' => $business->owner_user_id, 'sent_at' => now()]);
            $customer = $request->customer ?: $business->customers()->firstOrCreate($request->email ? ['email' => $request->email] : ['phone' => $request->phone], ['name' => 'Product alert customer', 'type' => 'individual', 'currency' => $business->currency, 'status' => 'active']);
            $delivery = CampaignDelivery::firstOrCreate(['campaign_id' => $campaign->getKey(), 'customer_id' => $customer->getKey(), 'channel' => $channel], ['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'destination_hash' => hash('sha256', Str::lower($request->email ?: $request->phone)), 'provider' => 'mock', 'status' => 'queued']);
            $result = $this->providers->for($channel)->send($delivery, $customer, ['message' => $campaign->message, 'link' => route('public.products.show', $request->product->public_token)]);
            $delivery->update(['provider' => $result['provider'], 'provider_reference' => $result['reference'] ?? null, 'status' => $result['status'], 'sent_at' => now()]);
            CampaignEvent::create(['business_id' => $business->getKey(), 'campaign_id' => $campaign->getKey(), 'campaign_delivery_id' => $delivery->getKey(), 'event_type' => 'product_alert_sent', 'data' => ['request_id' => $request->getKey()], 'occurred_at' => now()]);
            $request->update(['status' => 'notified', 'notified_at' => now()]);
            $sent++;
        });

        return $sent;
    }
}
