<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class TableSession extends Model
{
    protected $fillable = ['business_id', 'location_id', 'service_point_id', 'assigned_user_id', 'public_token', 'guest_count', 'status', 'subtotal', 'paid_total', 'balance_total', 'opened_at', 'closed_at'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'subtotal' => 'decimal:2', 'paid_total' => 'decimal:2', 'balance_total' => 'decimal:2'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Order::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(TableSessionGuest::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(WaiterRequest::class);
    }
}
