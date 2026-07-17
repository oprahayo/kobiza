<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CacProviderSetting extends Model
{
    protected $fillable = ['provider', 'credentials', 'feature_flags', 'enabled'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'feature_flags' => 'array', 'enabled' => 'boolean'];
    }
}
