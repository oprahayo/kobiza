<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessSubscription extends Model
{
    protected $fillable = ['business_id', 'plan_name', 'status', 'trial_ends_at', 'renews_at', 'ends_at'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'renews_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
