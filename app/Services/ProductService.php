<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly ProductImageProcessor $images,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function create(Business $business, User $user, array $data): Product
    {
        $data['sku'] = $this->sku($business, $data['sku'] ?? null);
        $data['barcode_type'] = $data['barcode_type'] ?? 'code128';
        $data = $this->prepareVariants($business, $data);
        $this->validateSkus($business, $data);
        $this->validateBarcodes($business, $data);

        return DB::transaction(function () use ($business, $user, $data) {
            $product = Product::create([
                ...$this->attributes($data),
                'business_id' => $business->getKey(),
                'slug' => $this->uniqueSlug($business, $data['name']),
                'public_token' => Str::random(40),
                'created_by' => $user->getKey(),
            ]);

            $this->syncVariants($business, $product, $user, $data, true);
            $this->storeImages($business, $product, $data['images'] ?? []);

            $this->auditLogger->log(
                'product.created',
                $business,
                $user,
                $product,
                newValues: $product->only(['name', 'type', 'sku', 'selling_price', 'store_visible']),
            );

            return $product->fresh(['category', 'images', 'variants.optionValues.option']);
        });
    }

    public function update(Business $business, Product $product, User $user, array $data): Product
    {
        abort_unless($product->business_id === $business->getKey(), 404);
        $data['sku'] = $this->sku($business, $data['sku'] ?? $product->sku);
        $data['barcode_type'] = $data['barcode_type'] ?? $product->barcode_type ?? 'code128';
        $data = $this->prepareVariants($business, $data);
        $this->validateSkus($business, $data, $product);
        $this->validateBarcodes($business, $data, $product);

        return DB::transaction(function () use ($business, $product, $user, $data) {
            $old = $product->only([
                'name', 'type', 'category_id', 'selling_price', 'cost_price', 'sku',
                'store_visible', 'status',
            ]);
            $product->update($this->attributes($data));
            $this->syncVariants($business, $product, $user, $data, false);
            $this->storeImages($business, $product, $data['images'] ?? []);

            $this->auditLogger->log(
                'product.updated',
                $business,
                $user,
                $product,
                $old,
                $product->only(array_keys($old)),
            );

            return $product->fresh(['category', 'images', 'variants.optionValues.option']);
        });
    }

    public function archive(Business $business, Product $product, User $user): void
    {
        abort_unless($product->business_id === $business->getKey(), 404);

        DB::transaction(function () use ($business, $product, $user) {
            $product->update(['status' => 'archived', 'store_visible' => false]);
            $product->delete();
            $this->auditLogger->log('product.archived', $business, $user, $product, newValues: ['status' => 'archived']);
        });
    }

    public function duplicate(Business $business, Product $product, User $user): Product
    {
        abort_unless($product->business_id === $business->getKey(), 404);

        return DB::transaction(function () use ($business, $product, $user) {
            $copy = $product->replicate(['sku', 'barcode', 'public_token', 'created_by', 'slug', 'store_visible', 'status']);
            $copy->fill([
                'name' => $product->name.' copy',
                'slug' => $this->uniqueSlug($business, $product->name.' copy'),
                'sku' => $this->sku($business),
                'barcode' => null,
                'public_token' => Str::random(40),
                'store_visible' => false,
                'status' => 'draft',
                'created_by' => $user->getKey(),
            ]);
            $copy->save();

            foreach ($product->variants()->with('optionValues.option')->get() as $position => $variant) {
                $newVariant = $copy->variants()->create([
                    'business_id' => $business->getKey(),
                    'name' => $variant->name,
                    'selling_price' => $variant->selling_price,
                    'cost_price' => $variant->cost_price,
                    'sku' => null,
                    'barcode' => null,
                    'weight' => $variant->weight,
                    'status' => 'active',
                    'position' => $position,
                ]);
                $this->attachOptionValues($business, $copy, $newVariant, $variant->optionValues->map(fn ($value) => [
                    'option' => $value->option->name,
                    'value' => $value->value,
                ])->all());
            }

            foreach ($product->images as $image) {
                $copy->images()->create([
                    'business_id' => $business->getKey(),
                    'path' => $image->path,
                    'alt_text' => $image->alt_text,
                    'position' => $image->position,
                ]);
            }

            $this->auditLogger->log('product.duplicated', $business, $user, $copy, newValues: ['source_product_id' => $product->getKey()]);

            return $copy;
        });
    }

    private function attributes(array $data): array
    {
        return Arr::only($data, [
            'category_id', 'preparation_station_id', 'type', 'inventory_type', 'storage_area', 'name', 'short_description', 'description',
            'selling_price', 'cost_price', 'compare_at_price', 'sku', 'barcode', 'barcode_type',
            'unit', 'weight', 'tax_rate', 'low_stock_threshold', 'track_inventory',
            'allow_out_of_stock', 'store_visible', 'has_variations', 'status',
        ]);
    }

    private function syncVariants(Business $business, Product $product, User $user, array $data, bool $creating): void
    {
        $submitted = collect($data['variants'] ?? []);
        $keptIds = [];

        if (! $data['has_variations']) {
            if (! $creating && $product->variants()->whereHas('inventoryBalances', fn ($query) => $query->where('quantity', '!=', 0))->exists()) {
                throw ValidationException::withMessages([
                    'has_variations' => 'Move every variation stock quantity to zero before removing variations from this product.',
                ]);
            }

            $product->variants()->update(['status' => 'archived']);
            $product->variants()->delete();

            if ($creating && $data['track_inventory'] && (float) ($data['initial_stock'] ?? 0) > 0) {
                $location = $business->locations()->findOrFail($data['location_id']);
                $this->inventory->adjust(
                    $business,
                    $product,
                    $location,
                    null,
                    'add',
                    (float) $data['initial_stock'],
                    'opening_stock',
                    'Opening stock entered when the product was created.',
                    $user,
                    $product,
                );
            }

            return;
        }

        foreach ($submitted as $position => $variantData) {
            $variant = isset($variantData['id'])
                ? $product->variants()->withTrashed()->find($variantData['id'])
                : null;

            if ($variant && $variant->trashed()) {
                $variant->restore();
            }

            $variant ??= new ProductVariant([
                'business_id' => $business->getKey(),
                'product_id' => $product->getKey(),
            ]);
            $wasNew = ! $variant->exists;
            $optionValues = collect($variantData['option_values'] ?? [])
                ->filter(fn ($option) => filled($option['option'] ?? null) && filled($option['value'] ?? null))
                ->values();
            $name = filled($variantData['name'] ?? null)
                ? $variantData['name']
                : $optionValues->pluck('value')->implode(' / ');

            $variant->fill([
                'name' => $name ?: 'Variation '.($position + 1),
                'selling_price' => $variantData['selling_price'] ?? null,
                'cost_price' => $variantData['cost_price'] ?? null,
                'sku' => filled($variantData['sku'] ?? null) ? Str::upper(trim($variantData['sku'])) : null,
                'barcode' => filled($variantData['barcode'] ?? null) ? Str::upper(trim((string) $variantData['barcode'])) : null,
                'barcode_type' => $variantData['barcode_type'] ?? 'code128',
                'weight' => $variantData['weight'] ?? null,
                'status' => 'active',
                'position' => $position,
            ]);
            $variant->save();
            $keptIds[] = $variant->getKey();
            $this->attachOptionValues($business, $product, $variant, $optionValues->all());

            if ($wasNew && $data['track_inventory'] && (float) ($variantData['stock'] ?? 0) > 0) {
                $location = $business->locations()->findOrFail($data['location_id']);
                $this->inventory->adjust(
                    $business,
                    $product,
                    $location,
                    $variant,
                    'add',
                    (float) $variantData['stock'],
                    'opening_stock',
                    'Opening stock entered when the variation was created.',
                    $user,
                    $product,
                );
            }
        }

        $removedWithStock = $product->variants()
            ->whereNotIn('id', $keptIds)
            ->whereHas('inventoryBalances', fn ($query) => $query->where('quantity', '!=', 0))
            ->exists();

        if ($removedWithStock) {
            throw ValidationException::withMessages([
                'variants' => 'A removed variation still has stock. Adjust it to zero before removing it.',
            ]);
        }

        $product->variants()->whereNotIn('id', $keptIds)->get()->each(function (ProductVariant $variant) {
            $variant->update(['status' => 'archived']);
            $variant->delete();
        });
    }

    private function attachOptionValues(Business $business, Product $product, ProductVariant $variant, array $values): void
    {
        $valueIds = [];

        foreach ($values as $position => $valueData) {
            $optionName = Str::of($valueData['option'])->trim()->title()->toString();
            $valueName = Str::of($valueData['value'])->trim()->toString();
            $option = ProductOption::firstOrCreate(
                ['product_id' => $product->getKey(), 'name' => $optionName],
                ['business_id' => $business->getKey(), 'position' => $position],
            );
            $value = ProductOptionValue::firstOrCreate(
                ['product_option_id' => $option->getKey(), 'value' => $valueName],
                ['business_id' => $business->getKey(), 'position' => $position],
            );
            $valueIds[] = $value->getKey();
        }

        $variant->optionValues()->sync($valueIds);
    }

    /** @param array<int, UploadedFile> $files */
    private function storeImages(Business $business, Product $product, array $files): void
    {
        $currentCount = $product->images()->count();

        if ($currentCount + count($files) > 5) {
            throw ValidationException::withMessages(['images' => 'A product can have up to five images.']);
        }

        foreach ($files as $offset => $file) {
            $product->images()->create([
                'business_id' => $business->getKey(),
                'path' => $this->images->store($file, $business->getKey()),
                'alt_text' => $product->name,
                'position' => $currentCount + $offset,
            ]);
        }
    }

    private function validateSkus(Business $business, array $data, ?Product $product = null): void
    {
        $skus = collect([$data['sku'] ?? null])
            ->merge(collect($data['variants'] ?? [])->pluck('sku'))
            ->filter()
            ->map(fn ($sku) => Str::upper(trim($sku)));

        if ($skus->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['sku' => 'Each product and variation SKU must be unique.']);
        }

        if ($skus->isEmpty()) {
            return;
        }

        $productConflict = Product::withTrashed()
            ->where('business_id', $business->getKey())
            ->when($product, fn ($query) => $query->whereKeyNot($product->getKey()))
            ->whereIn('sku', $skus)
            ->exists();
        $variantConflict = ProductVariant::withTrashed()
            ->where('business_id', $business->getKey())
            ->when($product, fn ($query) => $query->where('product_id', '!=', $product->getKey()))
            ->whereIn('sku', $skus)
            ->exists();

        if ($productConflict || $variantConflict) {
            throw ValidationException::withMessages(['sku' => 'One of these SKUs is already used in this business.']);
        }
    }

    private function uniqueSlug(Business $business, string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $suffix = 2;

        while (Product::withTrashed()->where('business_id', $business->getKey())->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function validateBarcodes(Business $business, array $data, ?Product $product = null): void
    {
        $barcodes = collect([$data['barcode'] ?? null])
            ->merge(collect($data['variants'] ?? [])->pluck('barcode'))
            ->filter()
            ->map(fn ($barcode) => Str::upper(trim((string) $barcode)));

        if ($barcodes->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['barcode' => 'Each product and variation barcode must be unique.']);
        }

        if ($barcodes->isEmpty()) {
            return;
        }

        $productConflict = Product::withTrashed()->where('business_id', $business->getKey())
            ->when($product, fn ($query) => $query->whereKeyNot($product->getKey()))
            ->whereIn('barcode', $barcodes)->exists();
        $variantConflict = ProductVariant::withTrashed()->where('business_id', $business->getKey())
            ->when($product, fn ($query) => $query->where('product_id', '!=', $product->getKey()))
            ->whereIn('barcode', $barcodes)->exists();

        if ($productConflict || $variantConflict) {
            throw ValidationException::withMessages(['barcode' => 'One of these barcodes is already used in this business.']);
        }
    }

    private function sku(Business $business, ?string $submitted = null): string
    {
        if (filled($submitted)) {
            return Str::upper(trim($submitted));
        }

        do {
            $sku = 'KBZ-'.Str::upper(Str::random(8));
        } while (Product::withTrashed()->where('business_id', $business->getKey())->where('sku', $sku)->exists()
            || ProductVariant::withTrashed()->where('business_id', $business->getKey())->where('sku', $sku)->exists());

        return $sku;
    }

    private function prepareVariants(Business $business, array $data): array
    {
        if (! ($data['has_variations'] ?? false)) {
            return $data;
        }

        $data['variants'] = collect($data['variants'] ?? [])->map(function (array $variant) use ($business) {
            $variant['sku'] = $this->sku($business, $variant['sku'] ?? null);
            $variant['barcode_type'] = $variant['barcode_type'] ?? $this->barcodeType($variant['barcode'] ?? null);

            return $variant;
        })->all();

        return $data;
    }

    private function barcodeType(?string $barcode): string
    {
        if (! $barcode || ! ctype_digit($barcode)) {
            return 'code128';
        }

        return match (strlen($barcode)) {
            13 => 'ean13',
            12 => 'upca',
            8 => 'ean8',
            default => 'code128',
        };
    }
}
