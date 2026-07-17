<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CacService extends Model
{
    protected $fillable = ['code', 'name', 'service_type', 'provider_cost', 'customer_price', 'tax_rate', 'refundable_amount', 'non_refundable_amount', 'permitted_fields', 'enabled'];

    protected function casts(): array
    {
        return ['permitted_fields' => 'array', 'enabled' => 'boolean'];
    }
}
