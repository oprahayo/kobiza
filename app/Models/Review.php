<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Review extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified_purchase' => 'boolean', 'replied_at' => 'datetime', 'moderated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (Review $review) {
            if ($review->isDirty(['rating', 'review_text', 'customer_id', 'order_id', 'product_id'])) {
                throw new LogicException('Customer review content is immutable.');
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
