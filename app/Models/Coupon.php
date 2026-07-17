<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Coupon extends Model
{
    protected $fillable = [
        'business_id', 'public_token', 'code', 'name', 'discount_type', 'discount_value', 'minimum_order',
        'usage_limit', 'used_count', 'one_per_customer', 'product_ids', 'category_ids',
        'location_ids', 'segment_ids', 'channels', 'starts_at', 'expires_at', 'status',
        'created_by', 'paused_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'minimum_order' => 'decimal:2',
            'one_per_customer' => 'boolean',
            'product_ids' => 'array',
            'category_ids' => 'array',
            'location_ids' => 'array',
            'segment_ids' => 'array',
            'channels' => 'array',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'paused_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
