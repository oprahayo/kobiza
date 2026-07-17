<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $fillable = [
        'business_id', 'customer_id', 'order_id', 'public_token', 'reference',
        'method', 'provider', 'gateway_reference', 'currency', 'amount', 'status',
        'payment_date', 'proof_path', 'notes', 'provider_payload', 'recorded_by',
        'verified_by', 'verified_at',
    ];

    protected function casts(): array
    {
        return ['payment_date' => 'datetime', 'verified_at' => 'datetime', 'provider_payload' => 'array'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }
}
