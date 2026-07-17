<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\CustomerConsent;

class ConsentService
{
    public function record(Business $business, Customer $customer, string $type, string $channel, bool $granted, string $source, ?string $ip = null): CustomerConsent
    {
        abort_unless($customer->business_id === $business->getKey(), 404);
        $consent = CustomerConsent::create(['business_id' => $business->getKey(), 'customer_id' => $customer->getKey(), 'communication_type' => $type, 'channel' => $channel, 'granted' => $granted, 'source' => $source, 'recorded_at' => now(), 'withdrawn_at' => $granted ? null : now(), 'ip_address' => $ip]);
        if ($type === 'promotional') {
            $field = match ($channel) {
                'email' => 'promotional_email', 'whatsapp' => 'promotional_whatsapp', 'sms' => 'promotional_sms', default => null
            };
            if ($field) {
                $customer->update([$field => $granted]);
            }
        }

        return $consent;
    }

    public function allows(Customer $customer, string $type, string $channel): bool
    {
        if ($type === 'transactional') {
            return true;
        }
        $latest = $customer->consents()->where('communication_type', $type)->where('channel', $channel)->latest('id')->first();

        return $latest ? (bool) $latest->granted : (bool) $customer->{match ($channel) {
            'email' => 'promotional_email', 'whatsapp' => 'promotional_whatsapp', 'sms' => 'promotional_sms', default => 'promotional_email'
        }};
    }
}
