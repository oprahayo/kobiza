<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = ['business_id', 'location_id', 'customer_id', 'cart_id', 'coupon_id', 'table_session_id', 'service_point_id', 'order_number', 'client_reference', 'public_token', 'channel', 'currency', 'subtotal', 'discount_total', 'tax_total', 'shipping_total', 'grand_total', 'paid_total', 'balance_total', 'payment_status', 'payment_method', 'fulfilment_status', 'status', 'hospitality_status', 'promotion_snapshot', 'marketing_token', 'referral_code', 'customer_note', 'internal_note', 'reservation_expires_at', 'stock_finalized_at', 'created_by'];

    protected function casts(): array
    {
        return ['reservation_expires_at' => 'datetime', 'stock_finalized_at' => 'datetime', 'promotion_snapshot' => 'array'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function fulfilment(): HasOne
    {
        return $this->hasOne(Fulfilment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function tableSession(): BelongsTo
    {
        return $this->belongsTo(TableSession::class);
    }

    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class);
    }

    public function stationRoutes(): HasMany
    {
        return $this->hasMany(OrderStationRoute::class);
    }
}
