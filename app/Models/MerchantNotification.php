<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantNotification extends Model
{
    protected $fillable = ['business_id', 'user_id', 'type', 'priority', 'title', 'message', 'action_url', 'data', 'read_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }
}
