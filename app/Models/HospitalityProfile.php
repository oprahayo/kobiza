<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HospitalityProfile extends Model
{
    protected $fillable = ['business_id', 'enabled', 'template', 'allow_pay_later', 'auto_assign_staff', 'order_sound_default', 'opening_hours', 'settings'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'allow_pay_later' => 'boolean', 'auto_assign_staff' => 'boolean', 'order_sound_default' => 'boolean', 'opening_hours' => 'array', 'settings' => 'array'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
