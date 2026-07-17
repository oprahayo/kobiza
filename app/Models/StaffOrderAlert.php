<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffOrderAlert extends Model
{
    protected $fillable = ['business_id', 'user_id', 'order_id', 'service_point_id', 'type', 'title', 'message', 'data', 'seen_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'seen_at' => 'datetime'];
    }
}
