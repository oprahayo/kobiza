<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = [
        'business_id', 'name', 'type', 'address', 'city', 'state', 'country',
        'phone', 'allows_pickup', 'is_shipping_origin', 'is_default_pos', 'pickup_hours', 'pickup_instructions', 'status',
    ];

    protected function casts(): array
    {
        return [
            'allows_pickup' => 'boolean',
            'is_shipping_origin' => 'boolean',
            'is_default_pos' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    public function venueAreas(): HasMany
    {
        return $this->hasMany(VenueArea::class);
    }

    public function servicePoints(): HasMany
    {
        return $this->hasMany(ServicePoint::class);
    }
}
