<?php

namespace App\Services\Messaging;

use App\Contracts\MessagingProviderInterface;

class MessagingProviderManager
{
    public function for(string $channel, bool $mock = false): MessagingProviderInterface
    {
        if ($mock || app()->environment('testing')) {
            return app(MockMessagingProvider::class);
        }

        return match ($channel) {
            'email' => app(EmailProvider::class),
            'whatsapp' => app(WhatsAppProvider::class),
            'sms' => app(SmsProvider::class),
            default => app(MockMessagingProvider::class),
        };
    }
}
