<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePointAssignment extends Model
{
    protected $fillable = ['business_id', 'service_point_id', 'user_id', 'role', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
