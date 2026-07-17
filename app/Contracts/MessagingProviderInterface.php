<?php

namespace App\Contracts;

use App\Models\CampaignDelivery;
use App\Models\Customer;

interface MessagingProviderInterface
{
    public function send(CampaignDelivery $delivery, Customer $customer, array $content): array;
}
