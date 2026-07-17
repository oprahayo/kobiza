<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerStatementLink extends Model
{
    protected $fillable = ['business_id', 'customer_id', 'public_token', 'date_from', 'date_to', 'expires_at', 'last_accessed_at', 'access_count', 'created_by'];

    protected function casts(): array
    {
        return ['date_from' => 'date', 'date_to' => 'date', 'expires_at' => 'datetime', 'last_accessed_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
