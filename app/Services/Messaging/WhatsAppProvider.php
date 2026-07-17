<?php

namespace App\Services\Messaging;

use App\Contracts\MessagingProviderInterface;
use App\Models\CampaignDelivery;
use App\Models\Customer;

class WhatsAppProvider implements MessagingProviderInterface
{
    public function send(CampaignDelivery $delivery, Customer $customer, array $content): array
    {
        return ['provider' => 'whatsapp', 'reference' => null, 'status' => 'failed', 'message' => 'Configure an approved WhatsApp Business provider before bulk sending.'];
    }
}
