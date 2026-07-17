<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'business_id', 'category_id', 'preparation_station_id', 'type', 'inventory_type', 'storage_area', 'name', 'slug', 'public_token', 'short_description',
        'description', 'selling_price', 'cost_price', 'last_purchase_cost', 'weighted_average_cost', 'compare_at_price', 'sku',
        'barcode', 'barcode_type', 'qr_scan_count', 'unit', 'weight', 'tax_rate', 'low_stock_threshold',
        'track_inventory', 'allow_out_of_stock', 'store_visible', 'has_variations',
        'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'last_purchase_cost' => 'decimal:2',
            'weighted_average_cost' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'weight' => 'decimal:3',
            'tax_rate' => 'decimal:4',
            'low_stock_threshold' => 'decimal:3',
            'track_inventory' => 'boolean',
            'allow_out_of_stock' => 'boolean',
            'store_visible' => 'boolean',
            'has_variations' => 'boolean',
            'qr_scan_count' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function preparationStation(): BelongsTo
    {
        return $this->belongsTo(PreparationStation::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function costHistory(): HasMany
    {
        return $this->hasMany(ProductCostHistory::class)->latest();
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'supplier_products')->withPivot(['product_variant_id', 'supplier_sku', 'last_cost', 'lead_time_days'])->withTimestamps();
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'collection_products');
    }

    public function alertRequests(): HasMany
    {
        return $this->hasMany(ProductAlertRequest::class);
    }
}
