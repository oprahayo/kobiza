<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyTransaction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'decimal:2', 'cashback' => 'decimal:2', 'balance_after' => 'decimal:2', 'expires_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
