<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePointEvent extends Model
{
    protected $fillable = ['business_id', 'service_point_id', 'table_session_id', 'user_id', 'event_type', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
