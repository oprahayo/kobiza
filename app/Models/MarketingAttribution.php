<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingAttribution extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_touch_at' => 'datetime', 'converted_at' => 'datetime', 'revenue' => 'decimal:2'];
    }
}
