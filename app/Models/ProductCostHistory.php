<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCostHistory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['previous_cost' => 'decimal:2', 'purchase_cost' => 'decimal:2', 'weighted_average_cost' => 'decimal:2', 'change_percent' => 'decimal:2', 'review_selling_price' => 'boolean'];
    }
}
