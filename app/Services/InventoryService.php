<?php

namespace App\Services;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function adjust(
        Business $business,
        Product $product,
        Location $location,
        ?ProductVariant $variant,
        string $mode,
        float $quantity,
        string $movementType,
        string $reason,
        User $user,
        ?Model $reference = null,
    ): InventoryMovement {
        $this->assertOwnership($business, $product, $location, $variant);

        if ($product->has_variations && ! $variant) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Choose the product variation whose stock should change.',
            ]);
        }

        if (! in_array($mode, ['add', 'deduct', 'replace'], true)) {
            throw ValidationException::withMessages(['mode' => 'Choose a valid stock adjustment.']);
        }

        if (($mode === 'replace' && $quantity < 0) || ($mode !== 'replace' && $quantity <= 0)) {
            throw ValidationException::withMessages(['quantity' => 'Enter a quantity greater than zero.']);
        }

        return DB::transaction(function () use ($business, $product, $location, $variant, $mode, $quantity, $movementType, $reason, $user, $reference) {
            $query = InventoryBalance::query()
                ->where('business_id', $business->getKey())
                ->where('location_id', $location->getKey())
                ->where('product_id', $product->getKey());

            $variant
                ? $query->where('product_variant_id', $variant->getKey())
                : $query->whereNull('product_variant_id');

            $balance = $query->lockForUpdate()->first();

            if (! $balance) {
                $balance = InventoryBalance::create([
                    'business_id' => $business->getKey(),
                    'location_id' => $location->getKey(),
                    'product_id' => $product->getKey(),
                    'product_variant_id' => $variant?->getKey(),
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'low_stock_threshold' => $product->low_stock_threshold,
                ]);
            }

            $before = (float) $balance->quantity;
            $after = match ($mode) {
                'add' => $before + $quantity,
                'deduct' => $before - $quantity,
                'replace' => $quantity,
            };

            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'This adjustment would make stock negative. The available quantity is '.number_format($before, 3, '.', '').'.',
                ]);
            }

            $change = $after - $before;
            $balance->update([
                'quantity' => $after,
                'low_stock_threshold' => $product->low_stock_threshold,
            ]);

            $movement = InventoryMovement::create([
                'business_id' => $business->getKey(),
                'location_id' => $location->getKey(),
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'movement_type' => $movementType,
                'quantity_before' => $before,
                'quantity_changed' => $change,
                'quantity_after' => $after,
                'reason' => $reason,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'created_by' => $user->getKey(),
            ]);

            $this->auditLogger->log(
                'inventory.adjusted',
                $business,
                $user,
                $product,
                ['quantity' => $before],
                [
                    'quantity' => $after,
                    'change' => $change,
                    'type' => $movementType,
                    'location_id' => $location->getKey(),
                    'variant_id' => $variant?->getKey(),
                    'reason' => $reason,
                ],
            );

            return $movement;
        });
    }

    public function reserve(Business $business, Product $product, Location $location, ?ProductVariant $variant, float $quantity): void
    {
        if (! $product->track_inventory || $product->type === 'service') {
            return;
        }
        $this->assertOwnership($business, $product, $location, $variant);
        $balance = $this->lockedBalance($business, $product, $location, $variant);
        $available = (float) $balance->quantity - (float) $balance->reserved_quantity;

        if (! $product->allow_out_of_stock && $available < $quantity) {
            throw ValidationException::withMessages(['items' => "{$product->name} only has ".number_format(max(0, $available), 3, '.', '').' available at this location.']);
        }

        $balance->increment('reserved_quantity', $quantity);
    }

    public function releaseReservation(Business $business, Product $product, Location $location, ?ProductVariant $variant, float $quantity): void
    {
        if (! $product->track_inventory || $product->type === 'service') {
            return;
        }
        $this->assertOwnership($business, $product, $location, $variant);
        $balance = $this->lockedBalance($business, $product, $location, $variant);
        $balance->update(['reserved_quantity' => max(0, (float) $balance->reserved_quantity - $quantity)]);
    }

    public function finaliseReservation(Business $business, Product $product, Location $location, ?ProductVariant $variant, float $quantity, ?User $user = null, ?Model $reference = null): void
    {
        if (! $product->track_inventory || $product->type === 'service') {
            return;
        }

        $this->assertOwnership($business, $product, $location, $variant);
        $balance = $this->lockedBalance($business, $product, $location, $variant);
        $before = (float) $balance->quantity;
        $reservedBefore = (float) $balance->reserved_quantity;

        if (! $product->allow_out_of_stock && ($before < $quantity || $reservedBefore < $quantity)) {
            throw ValidationException::withMessages(['stock' => "{$product->name} no longer has enough reserved stock to complete this order."]);
        }

        $after = $before - $quantity;
        $balance->update([
            'quantity' => $after,
            'reserved_quantity' => max(0, $reservedBefore - $quantity),
        ]);
        InventoryMovement::create([
            'business_id' => $business->getKey(),
            'location_id' => $location->getKey(),
            'product_id' => $product->getKey(),
            'product_variant_id' => $variant?->getKey(),
            'movement_type' => 'sale',
            'quantity_before' => $before,
            'quantity_changed' => -$quantity,
            'quantity_after' => $after,
            'reason' => 'Stock finalised for confirmed order.',
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'created_by' => $user?->getKey(),
        ]);
        $this->auditLogger->log('inventory.sale_finalised', $business, $user, $product, ['quantity' => $before, 'reserved' => $reservedBefore], ['quantity' => $after, 'reserved' => max(0, $reservedBefore - $quantity), 'order_id' => $reference?->getKey()]);
    }

    private function lockedBalance(Business $business, Product $product, Location $location, ?ProductVariant $variant): InventoryBalance
    {
        $query = InventoryBalance::where('business_id', $business->getKey())
            ->where('location_id', $location->getKey())
            ->where('product_id', $product->getKey());
        $variant ? $query->where('product_variant_id', $variant->getKey()) : $query->whereNull('product_variant_id');
        $balance = $query->lockForUpdate()->first();

        if (! $balance) {
            $balance = InventoryBalance::create([
                'business_id' => $business->getKey(),
                'location_id' => $location->getKey(),
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'quantity' => 0,
                'reserved_quantity' => 0,
                'low_stock_threshold' => $product->low_stock_threshold,
            ]);
        }

        return $balance;
    }

    private function assertOwnership(Business $business, Product $product, Location $location, ?ProductVariant $variant): void
    {
        abort_unless(
            $product->business_id === $business->getKey()
            && $location->business_id === $business->getKey()
            && (! $variant || ($variant->business_id === $business->getKey() && $variant->product_id === $product->getKey())),
            404,
        );
    }
}
