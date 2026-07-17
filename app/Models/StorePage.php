<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorePage extends Model
{
    protected $fillable = ['business_id', 'title', 'slug', 'content', 'status'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
