<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockPurchase extends Model
{
    protected $fillable = ['business_id', 'location_id', 'supplier', 'reference', 'total_amount', 'currency', 'purchased_at', 'attachment_path', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['purchased_at' => 'date', 'total_amount' => 'decimal:2'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockPurchaseItem::class);
    }
}
