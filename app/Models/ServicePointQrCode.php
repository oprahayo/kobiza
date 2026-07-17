<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePointQrCode extends Model
{
    protected $fillable = ['business_id', 'service_point_id', 'public_token', 'scan_count', 'last_scanned_at', 'status'];

    protected function casts(): array
    {
        return ['last_scanned_at' => 'datetime'];
    }

    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class);
    }
}
