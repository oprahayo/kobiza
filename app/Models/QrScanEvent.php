<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QrScanEvent extends Model
{
    protected $fillable = ['business_id', 'qr_type', 'scannable_type', 'scannable_id', 'session_token', 'referrer_host', 'device_category', 'added_to_cart_at', 'order_id'];

    protected function casts(): array
    {
        return ['added_to_cart_at' => 'datetime'];
    }
}
