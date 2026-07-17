<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyReward extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cost' => 'decimal:2', 'value' => 'decimal:2'];
    }
}
