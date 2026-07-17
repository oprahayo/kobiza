<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStationRoute extends Model
{
    protected $fillable = ['business_id', 'order_id', 'order_item_id', 'preparation_station_id', 'status', 'routed_at', 'started_at', 'ready_at'];

    protected function casts(): array
    {
        return ['routed_at' => 'datetime', 'started_at' => 'datetime', 'ready_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(PreparationStation::class, 'preparation_station_id');
    }
}
