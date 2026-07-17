<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\AuditLogger;
use App\Services\ProductService;
use App\Support\BusinessPresets;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $query = $business->products()->with(['category', 'images', 'inventoryBalances']);

        if ($request->input('status') === 'archived') {
            $query->onlyTrashed();
        } elseif ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $query
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%'.$request->string('search').'%';
                $query->where(fn ($query) => $query
                    ->where('name', 'like', $search)
                    ->orWhere('sku', 'like', $search)
                    ->orWhere('barcode', 'like', $search)
                    ->orWhereHas('variants', fn ($query) => $query->where('sku', 'like', $search)->orWhere('barcode', 'like', $search)));
            })
            ->when($request->filled('category'), fn ($query) => $query->where('category_id', $request->integer('category')))
            ->when($request->input('visibility') === 'visible', fn ($query) => $query->where('store_visible', true))
            ->when($request->input('visibility') === 'hidden', fn ($query) => $query->where('store_visible', false))
            ->when($request->input('stock') === 'out', fn ($query) => $query->whereDoesntHave('inventoryBalances', fn ($query) => $query->where('quantity', '>', 0)))
            ->when($request->input('stock') === 'low', fn ($query) => $query->whereHas('inventoryBalances', fn ($query) => $query->whereColumn('quantity', '<=', 'low_stock_threshold')->where('quantity', '>', 0)))
            ->latest('updated_at');

        $products = $query->paginate(15)->withQueryString()->through(fn (Product $product) => [
            'id' => $product->getKey(),
            'name' => $product->name,
            'type' => $product->type,
            'sku' => $product->sku,
            'selling_price' => $product->selling_price,
            'stock' => $product->inventoryBalances->sum(fn ($balance) => (float) $balance->quantity),
            'category' => $product->category?->only(['id', 'name']),
            'image_url' => $product->images->first()?->url,
            'store_visible' => $product->store_visible,
            'has_variations' => $product->has_variations,
            'status' => $product->trashed() ? 'archived' : $product->status,
            'updated_at' => $product->updated_at?->toISOString(),
        ]);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'categories' => $business->categories()->orderBy('position')->get(['id', 'name']),
            'filters' => $request->only(['search', 'category', 'stock', 'visibility', 'status']),
            'pendingBarcode' => $request->filled('assign_barcode') ? [
                'value' => $request->string('assign_barcode')->trim()->toString(),
                'format' => $request->string('format', 'code128')->trim()->toString(),
            ] : null,
            'currency' => $business->currency,
        ]);
    }

    public function create(Request $request, CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Products/Form', [
            'product' => null,
            'scannedCode' => $request->filled('barcode') ? [
                'value' => $request->string('barcode')->trim()->toString(),
                'format' => $request->string('format', 'code128')->trim()->toString(),
            ] : null,
            ...$this->formData($currentBusiness),
        ]);
    }

    public function store(StoreProductRequest $request, CurrentBusiness $currentBusiness, ProductService $service): RedirectResponse
    {
        $product = $service->create($currentBusiness->get(), $request->user(), $request->validated());

        return redirect()->route('products.show', $product)
            ->with('success', 'Product created, stock recorded, and customer codes generated.')
            ->with('product_created', true);
    }

    public function show(string $product, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->products()
            ->with([
                'category', 'images', 'options.values', 'variants.optionValues.option',
                'variants.inventoryBalances.location', 'inventoryBalances.location',
                'inventoryMovements' => fn ($query) => $query->with(['variant', 'location', 'user'])->latest('id')->limit(20),
            ])
            ->findOrFail($product);

        return Inertia::render('Products/Show', [
            'product' => $item,
            'stockTotal' => $item->inventoryBalances->sum(fn ($balance) => (float) $balance->quantity),
            'inventoryByLocation' => $item->inventoryBalances->map(fn ($balance) => [
                'id' => $balance->id,
                'location' => $balance->location?->name,
                'variant' => $balance->variant?->name,
                'quantity' => $balance->quantity,
                'reserved_quantity' => $balance->reserved_quantity,
            ])->values(),
            'salesSummary' => ['units_sold' => 0, 'revenue' => 0],
            'currency' => $business->currency,
            'codes' => [
                'sku' => $item->sku,
                'barcode_value' => $item->barcode ?: $item->sku,
                'barcode_type' => $item->barcode_type,
                'barcode_url' => route('products.codes.barcode', $item),
                'qr_url' => route('products.codes.qr', $item),
                'public_url' => route('public.products.show', $item->public_token),
                'scan_count' => $item->qr_scan_count,
            ],
            'variationCodes' => $item->variants->map(fn ($variant) => [
                'variant_id' => $variant->getKey(),
                'barcode_value' => $variant->barcode ?: $variant->sku,
                'barcode_type' => $variant->barcode_type,
                'barcode_url' => route('products.variants.codes.barcode', [$item, $variant]),
                'label_url' => route('products.variants.codes.labels', [$item, $variant, 'format' => 'single']),
            ])->values(),
            'justCreated' => (bool) session('product_created'),
        ]);
    }

    public function edit(Request $request, string $product, CurrentBusiness $currentBusiness): Response
    {
        $item = $currentBusiness->get()->products()
            ->with(['category', 'images', 'variants.optionValues.option', 'inventoryBalances'])
            ->findOrFail($product);

        return Inertia::render('Products/Form', [
            'product' => $item,
            'scannedCode' => $request->filled('barcode') ? [
                'value' => $request->string('barcode')->trim()->toString(),
                'format' => $request->string('format', 'code128')->trim()->toString(),
            ] : null,
            ...$this->formData($currentBusiness),
        ]);
    }

    public function update(StoreProductRequest $request, string $product, CurrentBusiness $currentBusiness, ProductService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->products()->findOrFail($product);
        $service->update($business, $item, $request->user(), $request->validated());

        return redirect()->route('products.show', $item)->with('success', 'Product changes saved.');
    }

    public function archive(Request $request, string $product, CurrentBusiness $currentBusiness, ProductService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->products()->findOrFail($product);
        $service->archive($business, $item, $request->user());

        return redirect()->route('products.index')->with('success', 'Product archived. Its history is preserved.');
    }

    public function duplicate(Request $request, string $product, CurrentBusiness $currentBusiness, ProductService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->products()->with(['images', 'variants.optionValues.option'])->findOrFail($product);
        $copy = $service->duplicate($business, $item, $request->user());

        return redirect()->route('products.edit', $copy)->with('success', 'Product duplicated as a draft with a new SKU and public code.');
    }

    public function visibility(Request $request, string $product, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->products()->findOrFail($product);
        $old = $item->store_visible;
        $item->update(['store_visible' => ! $old]);
        $auditLogger->log('product.visibility_changed', $business, $request->user(), $item, ['store_visible' => $old], ['store_visible' => ! $old]);

        return back()->with('success', $item->store_visible ? 'Product is now visible in your store.' : 'Product hidden from your store.');
    }

    public function destroyImage(Request $request, string $product, string $image, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->products()->findOrFail($product);
        $productImage = ProductImage::where('business_id', $business->getKey())
            ->where('product_id', $item->getKey())
            ->findOrFail($image);
        $path = $productImage->path;
        $productImage->delete();

        if (! ProductImage::where('path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }

        $auditLogger->log('product.image_removed', $business, $request->user(), $item, oldValues: ['image_path' => $path]);

        return back()->with('success', 'Product image removed.');
    }

    private function formData(CurrentBusiness $currentBusiness): array
    {
        $business = $currentBusiness->get();

        return [
            'categories' => $business->categories()->where('is_active', true)->orderBy('position')->get(['id', 'name', 'parent_id']),
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'currency' => $business->currency,
            'preset' => BusinessPresets::get($business->business_type ?: 'other'),
            'recentSelections' => [
                'categories' => $business->products()->whereNotNull('category_id')->latest()->limit(8)->pluck('category_id')->unique()->values(),
                'units' => $business->products()->latest()->limit(12)->pluck('unit')->filter()->unique()->values(),
            ],
            'stations' => $business->preparationStations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
