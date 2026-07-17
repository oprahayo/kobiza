<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreparationStation extends Model
{
    protected $fillable = ['business_id', 'location_id', 'name', 'type', 'status'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(OrderStationRoute::class);
    }
}
