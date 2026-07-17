<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fulfilment extends Model
{
    protected $fillable = [
        'business_id', 'order_id', 'shipping_rate_id', 'pickup_location_id', 'method', 'status',
        'recipient_name', 'recipient_phone', 'address_line', 'city', 'state', 'country',
        'tracking_number', 'shipping_provider', 'instructions', 'shipped_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return ['shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shippingRate(): BelongsTo
    {
        return $this->belongsTo(ShippingRate::class);
    }

    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'pickup_location_id');
    }
}
