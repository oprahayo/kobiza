<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyProgram extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['earn_rate' => 'decimal:4', 'minimum_spend' => 'decimal:2', 'point_value' => 'decimal:4', 'tiers' => 'array', 'rules' => 'array'];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(LoyaltyAccount::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }
}
