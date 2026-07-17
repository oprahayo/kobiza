<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $fillable = ['business_id', 'user_id', 'in_app_enabled', 'email_enabled', 'pwa_enabled', 'sound_enabled', 'event_preferences'];

    protected function casts(): array
    {
        return ['in_app_enabled' => 'boolean', 'email_enabled' => 'boolean', 'pwa_enabled' => 'boolean', 'sound_enabled' => 'boolean', 'event_preferences' => 'array'];
    }
}
