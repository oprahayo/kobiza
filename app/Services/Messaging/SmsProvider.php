<?php

namespace App\Services\Messaging;

use App\Contracts\MessagingProviderInterface;
use App\Models\CampaignDelivery;
use App\Models\Customer;

class SmsProvider implements MessagingProviderInterface
{
    public function send(CampaignDelivery $delivery, Customer $customer, array $content): array
    {
        return ['provider' => 'sms', 'reference' => null, 'status' => 'failed', 'message' => 'Configure an approved SMS provider before sending.'];
    }
}
