<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReferralProgram extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['referrer_reward' => 'decimal:2', 'new_customer_reward' => 'decimal:2', 'minimum_order' => 'decimal:2', 'fraud_rules' => 'array'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }
}
