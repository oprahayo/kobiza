<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CampaignDelivery;
use App\Models\MarketingAttribution;
use App\Models\Order;

class MarketingAutomationService
{
    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly ReferralService $referrals,
        private readonly AbandonedCartService $abandoned,
        private readonly CampaignService $campaigns,
        private readonly ProductAlertService $productAlerts,
        private readonly EventService $events,
    ) {}

    public function orderPaid(Business $business, Order $order): void
    {
        $this->events->confirmPaidOrder($business, $order);
        $this->loyalty->awardPaidOrder($business, $order);
        $this->referrals->qualifyPaidOrder($business, $order);
        $this->abandoned->recover($business, $order);
        if ($order->marketing_token) {
            $delivery = CampaignDelivery::where('business_id', $business->getKey())->where('public_token', $order->marketing_token)->first();
            MarketingAttribution::updateOrCreate(
                ['business_id' => $business->getKey(), 'attribution_token' => $order->marketing_token],
                ['campaign_id' => $delivery?->campaign_id, 'campaign_delivery_id' => $delivery?->getKey(), 'order_id' => $order->getKey(), 'source' => $delivery ? 'campaign' : 'marketing_link', 'medium' => $delivery?->channel, 'first_touch_at' => $delivery?->clicked_at ?: now(), 'converted_at' => now(), 'revenue' => $order->grand_total],
            );
        }
    }

    public function process(Business $business): array
    {
        return [
            'abandoned_identified' => $this->abandoned->identify($business),
            'abandoned_reminders' => $this->abandoned->processDue($business),
            'product_alerts' => $this->productAlerts->process($business),
            'referral_rewards' => $this->referrals->releaseDue($business),
            'loyalty_expiries' => $this->loyalty->expireDue($business),
        ];
    }

    public function processScheduledCampaigns(): int
    {
        return $this->campaigns->processScheduled();
    }
}
