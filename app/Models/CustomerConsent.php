<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerConsent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'recorded_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }
}
