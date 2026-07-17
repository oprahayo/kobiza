<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Str;

class ProductScanResolver
{
    public function resolve(Business $business, Location $location, string $rawValue, ?string $requestHost = null): ?array
    {
        abort_unless($location->business_id === $business->getKey() && $location->status === 'active', 404);

        $value = $this->normaliseValue($rawValue);
        $publicToken = $this->productToken($rawValue, $requestHost);

        $variant = ProductVariant::query()
            ->where('business_id', $business->getKey())
            ->where('status', 'active')
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->where(fn ($query) => $query->whereRaw('UPPER(barcode) = ?', [$value])->orWhereRaw('UPPER(sku) = ?', [$value]))
            ->with(['product.images', 'inventoryBalances' => fn ($query) => $query->where('location_id', $location->getKey())])
            ->first();

        if ($variant) {
            return $this->payload($variant->product, $variant, $location);
        }

        $product = Product::query()
            ->where('business_id', $business->getKey())
            ->where('status', 'active')
            ->when(
                $publicToken,
                fn ($query) => $query->where('public_token', $publicToken),
                fn ($query) => $query->where(fn ($query) => $query->whereRaw('UPPER(barcode) = ?', [$value])->orWhereRaw('UPPER(sku) = ?', [$value])),
            )
            ->with(['images', 'inventoryBalances' => fn ($query) => $query->where('location_id', $location->getKey())])
            ->first();

        return $product ? $this->payload($product, null, $location) : null;
    }

    public function cache(Business $business, Location $location): array
    {
        abort_unless($location->business_id === $business->getKey() && $location->status === 'active', 404);

        return $business->products()
            ->where('status', 'active')
            ->with([
                'variants' => fn ($query) => $query->where('status', 'active'),
                'inventoryBalances' => fn ($query) => $query->where('location_id', $location->getKey()),
            ])
            ->orderBy('id')
            ->get()
            ->flatMap(function (Product $product) use ($location) {
                if ($product->has_variations) {
                    return $product->variants->map(fn (ProductVariant $variant) => $this->cacheEntry($product, $variant, $location));
                }

                return [$this->cacheEntry($product, null, $location)];
            })
            ->values()
            ->all();
    }

    private function payload(Product $product, ?ProductVariant $variant, Location $location): array
    {
        $balance = $variant
            ? $variant->inventoryBalances->firstWhere('location_id', $location->getKey())
            : $product->inventoryBalances->first(fn ($item) => $item->location_id === $location->getKey() && $item->product_variant_id === null);
        $quantity = (float) ($balance?->quantity ?? 0);
        $reserved = (float) ($balance?->reserved_quantity ?? 0);

        return [
            'product' => [
                'id' => $product->getKey(),
                'name' => $product->name,
                'sku' => $product->sku,
                'type' => $product->type,
                'selling_price' => $variant?->selling_price ?? $product->selling_price,
                'tax_rate' => $product->tax_rate,
                'track_inventory' => $product->track_inventory,
                'allow_out_of_stock' => $product->allow_out_of_stock,
                'has_variations' => $product->has_variations,
                'image_url' => $product->images->first()?->url,
            ],
            'variation' => $variant ? [
                'id' => $variant->getKey(),
                'name' => $variant->name,
                'sku' => $variant->sku,
                'selling_price' => $variant->selling_price ?? $product->selling_price,
            ] : null,
            'location' => ['id' => $location->getKey(), 'name' => $location->name],
            'stock' => [
                'quantity' => $quantity,
                'reserved' => $reserved,
                'available' => max(0, $quantity - $reserved),
            ],
            'sellable' => $product->type !== 'physical' || ! $product->track_inventory || $product->allow_out_of_stock || ($quantity - $reserved) > 0,
        ];
    }

    private function cacheEntry(Product $product, ?ProductVariant $variant, Location $location): array
    {
        $payload = $this->payload($product, $variant, $location);

        return [
            'codes' => collect([
                $variant?->barcode,
                $variant?->sku,
                $product->barcode,
                $product->sku,
                route('public.products.scan', $product->public_token),
                route('public.products.show', $product->public_token),
            ])->filter()->map(fn ($code) => $this->normaliseValue($code))->unique()->values()->all(),
            ...$payload,
        ];
    }

    private function normaliseValue(string $value): string
    {
        return Str::upper(trim($value));
    }

    private function productToken(string $value, ?string $requestHost): ?string
    {
        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $host = parse_url($value, PHP_URL_HOST);
        if ($requestHost && $host && ! hash_equals(Str::lower($requestHost), Str::lower($host))) {
            return null;
        }

        $path = trim((string) parse_url($value, PHP_URL_PATH), '/');
        if (! preg_match('#^(?:q/)?p/([A-Za-z0-9]{40})$#', $path, $matches)) {
            return null;
        }

        return $matches[1];
    }
}
