<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'minimum_spend' => 'decimal:2', 'conditions' => 'array', 'rewards' => 'array', 'channels' => 'array', 'location_ids' => 'array', 'product_ids' => 'array', 'category_ids' => 'array', 'segment_ids' => 'array', 'stackable' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }
}
