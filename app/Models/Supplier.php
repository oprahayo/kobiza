<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = [
        'business_id', 'public_token', 'name', 'company_name', 'email', 'phone', 'supply_description',
        'address', 'city', 'state', 'country', 'tax_number', 'bank_name', 'bank_account_name',
        'bank_account_number', 'payment_terms_days', 'balance_cache', 'credit_balance', 'notes',
        'cac_registration_number', 'cac_entity_type', 'cac_verified_at', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['cac_verified_at' => 'datetime', 'balance_cache' => 'decimal:2', 'credit_balance' => 'decimal:2'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(CacVerification::class, 'subject_id')->where('subject_type', 'supplier');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function stockReceipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SupplierReturn::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SupplierTransaction::class)->orderBy('transaction_date')->orderBy('id');
    }

    public function notesList(): HasMany
    {
        return $this->hasMany(SupplierNote::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupplierDocument::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'supplier_products')->withPivot(['product_variant_id', 'supplier_sku', 'last_cost', 'lead_time_days'])->withTimestamps();
    }
}
