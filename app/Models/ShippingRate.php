<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingRate extends Model
{
    protected $fillable = ['business_id', 'name', 'type', 'country', 'state', 'city', 'zone_name', 'rate', 'free_shipping_threshold', 'estimated_delivery', 'position', 'status'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'free_shipping_threshold' => 'decimal:2'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
