<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierProduct extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_cost' => 'decimal:2'];
    }
}
