<?php

namespace App\Services;

use App\Models\Business;

class MarketingReportService
{
    public function overview(Business $business): array
    {
        return [
            'active_promotions' => $business->promotions()->where('status', 'active')->count(),
            'active_coupons' => $business->coupons()->where('status', 'active')->count(),
            'campaigns_sent' => $business->campaigns()->where('status', 'sent')->count(),
            'messages_delivered' => $business->campaigns()->withCount(['deliveries as delivered' => fn ($q) => $q->where('status', 'delivered')])->get()->sum('delivered'),
            'abandoned_carts' => $business->carts()->whereHas('abandonedRecovery', fn ($q) => $q->whereIn('status', ['eligible', 'reminding']))->count(),
            'recovered_carts' => $business->carts()->whereHas('abandonedRecovery', fn ($q) => $q->where('status', 'recovered'))->count(),
            'loyalty_members' => $business->loyaltyPrograms()->withCount('accounts')->get()->sum('accounts_count'),
            'pending_reviews' => $business->reviews()->where('status', 'pending')->count(),
            'attributed_orders' => $business->marketingAttributions()->whereNotNull('order_id')->count(),
            'attributed_revenue' => (float) $business->marketingAttributions()->sum('revenue'),
        ];
    }

    public function campaignRows(Business $business): array
    {
        return $business->campaigns()->withCount(['deliveries', 'deliveries as delivered_count' => fn ($q) => $q->where('status', 'delivered'), 'deliveries as clicked_count' => fn ($q) => $q->whereNotNull('clicked_at')])->latest()->get()->map(fn ($campaign) => ['name' => $campaign->name, 'channel' => $campaign->channel, 'status' => $campaign->status, 'recipients' => $campaign->deliveries_count, 'delivered' => $campaign->delivered_count, 'clicked' => $campaign->clicked_count, 'revenue' => (float) $business->marketingAttributions()->where('campaign_id', $campaign->getKey())->sum('revenue')])->all();
    }
}
