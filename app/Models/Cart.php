<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Cart extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Cart $cart) {
            $cart->public_token ??= Str::random(40);
            $cart->last_activity_at ??= now();
        });
    }

    protected $fillable = ['business_id', 'public_token', 'location_id', 'customer_id', 'session_id', 'channel', 'currency', 'subtotal', 'discount_total', 'tax_total', 'shipping_total', 'grand_total', 'status', 'customer_note', 'internal_note', 'contact_name', 'contact_email', 'contact_phone', 'last_activity_at', 'marketing_closed_at', 'created_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_activity_at' => 'datetime', 'marketing_closed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function abandonedRecovery(): HasOne
    {
        return $this->hasOne(AbandonedCartRecovery::class);
    }
}
