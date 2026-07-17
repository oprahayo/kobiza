<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServicePoint extends Model
{
    protected $fillable = ['business_id', 'location_id', 'venue_area_id', 'code', 'name', 'type', 'capacity', 'status'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(VenueArea::class, 'venue_area_id');
    }

    public function seats(): HasMany
    {
        return $this->hasMany(ServicePointSeat::class);
    }

    public function qrCode(): HasOne
    {
        return $this->hasOne(ServicePointQrCode::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ServicePointAssignment::class)->where('active', true);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServicePointEvent::class);
    }
}
