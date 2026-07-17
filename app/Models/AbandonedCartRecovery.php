<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AbandonedCartRecovery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['free_delivery' => 'boolean', 'eligible_at' => 'datetime', 'next_reminder_at' => 'datetime', 'recovered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AbandonedCartReminder::class);
    }
}
