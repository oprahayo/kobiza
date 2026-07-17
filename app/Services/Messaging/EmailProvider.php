<?php

namespace App\Services\Messaging;

use App\Contracts\MessagingProviderInterface;
use App\Models\CampaignDelivery;
use App\Models\Customer;
use Illuminate\Support\Str;

class EmailProvider implements MessagingProviderInterface
{
    public function send(CampaignDelivery $delivery, Customer $customer, array $content): array
    {
        return ['provider' => 'email', 'reference' => 'email-'.Str::lower(Str::random(16)), 'status' => 'sent'];
    }
}
