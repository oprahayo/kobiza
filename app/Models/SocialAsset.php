<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialAsset extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['brand_snapshot' => 'array'];
    }
}
