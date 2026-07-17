<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreSetting extends Model
{
    protected $fillable = [
        'business_id', 'name', 'status', 'theme', 'brand_color', 'whatsapp', 'address',
        'online_only', 'delivery_enabled', 'pickup_enabled', 'paystack_enabled',
        'bank_transfer_enabled', 'pay_at_pickup_enabled', 'cash_on_delivery_enabled',
        'reservation_minutes', 'announcement', 'product_card_style', 'homepage_sections', 'policies',
    ];

    protected function casts(): array
    {
        return [
            'online_only' => 'boolean', 'delivery_enabled' => 'boolean', 'pickup_enabled' => 'boolean',
            'paystack_enabled' => 'boolean', 'bank_transfer_enabled' => 'boolean',
            'pay_at_pickup_enabled' => 'boolean', 'cash_on_delivery_enabled' => 'boolean',
            'homepage_sections' => 'array', 'policies' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
