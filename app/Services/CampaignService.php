<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignEvent;
use App\Models\Customer;
use App\Models\User;
use App\Services\Messaging\MessagingProviderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CampaignService
{
    public function __construct(private readonly MessagingProviderManager $providers, private readonly ConsentService $consents, private readonly AuditLogger $auditLogger) {}

    public function send(Business $business, Campaign $campaign, User $user, bool $test = false, ?Customer $testCustomer = null): int
    {
        abort_unless($campaign->business_id === $business->getKey(), 404);
        if (! in_array($campaign->status, ['draft', 'approved', 'scheduled'], true) && ! $test) {
            throw ValidationException::withMessages(['campaign' => 'Campaign cannot be sent in its current state.']);
        }
        if ($campaign->requires_approval && ! $campaign->approved_at && ! $test) {
            throw ValidationException::withMessages(['campaign' => 'This campaign requires approval before sending.']);
        }
        $customers = $test ? collect([$testCustomer ?: $business->customers()->whereNotNull($this->destinationField($campaign->channel))->first()])->filter() : ($campaign->segment ? $campaign->segment->customers : $business->customers()->where('status', 'active')->get());
        $sent = 0;
        foreach ($customers as $customer) {
            $destination = $customer->{$this->destinationField($campaign->channel)};
            if (! $destination || (! $test && ! $this->consents->allows($customer, 'promotional', $campaign->channel))) {
                continue;
            }
            $delivery = CampaignDelivery::firstOrCreate(
                ['campaign_id' => $campaign->getKey(), 'customer_id' => $customer->getKey(), 'channel' => $campaign->channel],
                ['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'destination_hash' => hash('sha256', Str::lower($destination)), 'provider' => app()->environment('testing') ? 'mock' : $campaign->channel, 'status' => 'queued'],
            );
            if (! $delivery->wasRecentlyCreated && in_array($delivery->status, ['sent', 'delivered'], true)) {
                continue;
            }
            $link = route('public.campaign.click', $delivery->public_token);
            $result = $this->providers->for($campaign->channel, $test)->send($delivery, $customer, ['subject' => strip_tags((string) $campaign->subject), 'message' => strip_tags($campaign->message), 'link' => $link]);
            $delivery->update(['provider' => $result['provider'], 'provider_reference' => $result['reference'] ?? null, 'status' => $result['status'], 'failure_message' => $result['message'] ?? null, 'sent_at' => in_array($result['status'], ['sent', 'delivered'], true) ? now() : null, 'delivered_at' => $result['status'] === 'delivered' ? now() : null]);
            CampaignEvent::create(['business_id' => $business->getKey(), 'campaign_id' => $campaign->getKey(), 'campaign_delivery_id' => $delivery->getKey(), 'event_type' => $result['status'], 'data' => ['provider_reference' => $result['reference'] ?? null], 'occurred_at' => now()]);
            if (in_array($result['status'], ['sent', 'delivered'], true)) {
                $sent++;
            }
        }
        if (! $test) {
            $campaign->update(['status' => 'sent', 'sent_at' => now()]);
            $this->auditLogger->log('campaign.sent', $business, $user, $campaign, newValues: ['recipients' => $sent, 'channel' => $campaign->channel]);
        }

        return $sent;
    }

    public function approve(Business $business, Campaign $campaign, User $user): Campaign
    {
        abort_unless($campaign->business_id === $business->getKey(), 404);
        $campaign->update(['status' => $campaign->scheduled_at ? 'scheduled' : 'approved', 'approved_by' => $user->getKey(), 'approved_at' => now()]);
        $this->auditLogger->log('campaign.approved', $business, $user, $campaign);

        return $campaign->fresh();
    }

    public function processScheduled(): int
    {
        $sent = 0;
        Campaign::with(['business', 'creator'])
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->where(fn ($query) => $query->where('requires_approval', false)->orWhereNotNull('approved_at'))
            ->orderBy('id')
            ->each(function (Campaign $campaign) use (&$sent): void {
                if (! $campaign->creator || ! $campaign->business || $campaign->business->status !== 'active') {
                    return;
                }

                try {
                    $sent += $this->send($campaign->business, $campaign, $campaign->creator);
                } catch (\Throwable $error) {
                    report($error);
                }
            });

        return $sent;
    }

    public function click(CampaignDelivery $delivery): string
    {
        DB::transaction(function () use ($delivery) {
            $delivery = CampaignDelivery::whereKey($delivery->getKey())->lockForUpdate()->firstOrFail();
            $delivery->update(['clicked_at' => $delivery->clicked_at ?: now()]);
            CampaignEvent::firstOrCreate(['campaign_delivery_id' => $delivery->getKey(), 'event_type' => 'clicked'], ['business_id' => $delivery->business_id, 'campaign_id' => $delivery->campaign_id, 'data' => [], 'occurred_at' => now()]);
        });

        return $delivery->public_token;
    }

    private function destinationField(string $channel): string
    {
        return match ($channel) {
            'email' => 'email', 'whatsapp' => 'whatsapp', 'sms' => 'phone', default => 'email'
        };
    }
}
