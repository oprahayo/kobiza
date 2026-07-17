<?php

namespace App\Http\Controllers;

use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $query = $business->products()->with(['category', 'images', 'inventoryBalances.location', 'inventoryBalances.variant']);

        $query
            ->when($request->filled('search'), fn ($query) => $query->where('name', 'like', '%'.$request->string('search').'%'))
            ->when($request->filled('category'), fn ($query) => $query->where('category_id', $request->integer('category')))
            ->when($request->filled('inventory_type'), fn ($query) => $query->where('inventory_type', $request->string('inventory_type')))
            ->when($request->filled('station'), fn ($query) => $query->where('preparation_station_id', $request->integer('station')))
            ->when($request->filled('storage_area'), fn ($query) => $query->where('storage_area', $request->string('storage_area')))
            ->when($request->filled('location'), fn ($query) => $query->whereHas('inventoryBalances', fn ($query) => $query->where('location_id', $request->integer('location'))))
            ->when($request->input('stock') === 'out', fn ($query) => $query->whereDoesntHave('inventoryBalances', fn ($query) => $query->where('quantity', '>', 0)))
            ->when($request->input('stock') === 'low', fn ($query) => $query->whereHas('inventoryBalances', fn ($query) => $query->whereColumn('quantity', '<=', 'low_stock_threshold')->where('quantity', '>', 0)))
            ->orderBy('name');

        $products = $query->paginate(15)->withQueryString()->through(fn (Product $product) => [
            'id' => $product->getKey(),
            'name' => $product->name,
            'sku' => $product->sku,
            'category' => $product->category?->name,
            'image_url' => $product->images->first()?->url,
            'quantity' => $product->inventoryBalances->sum(fn ($balance) => (float) $balance->quantity),
            'reserved' => $product->inventoryBalances->sum(fn ($balance) => (float) $balance->reserved_quantity),
            'threshold' => $product->low_stock_threshold,
            'locations' => $product->inventoryBalances->map(fn ($balance) => [
                'location' => $balance->location?->name,
                'variant' => $balance->variant?->name,
                'quantity' => $balance->quantity,
            ])->values(),
        ]);

        $balances = InventoryBalance::where('business_id', $business->getKey())
            ->whereHas('product', fn ($query) => $query->whereNull('products.deleted_at'))
            ->with(['product', 'variant'])
            ->get();
        $grouped = $balances->groupBy('product_id');

        return Inertia::render('Inventory/Index', [
            'products' => $products,
            'stats' => [
                'products' => $business->products()->count(),
                'stock_value' => $balances->sum(function ($balance) {
                    $cost = (float) ($balance->variant?->cost_price ?? $balance->product?->cost_price ?? 0);

                    return (float) $balance->quantity * $cost;
                }),
                'low_stock' => $grouped->filter(fn ($items) => $items->sum(fn ($item) => (float) $item->quantity) > 0 && $items->sum(fn ($item) => (float) $item->quantity) <= (float) $items->first()->product->low_stock_threshold)->count(),
                'out_of_stock' => max(0, $business->products()->where('track_inventory', true)->count() - $grouped->filter(fn ($items) => $items->sum(fn ($item) => (float) $item->quantity) > 0)->count()),
            ],
            'categories' => $business->categories()->orderBy('position')->get(['id', 'name']),
            'stations' => $business->preparationStations()->orderBy('name')->get(['id', 'name']),
            'storageAreas' => $business->products()->whereNotNull('storage_area')->distinct()->orderBy('storage_area')->pluck('storage_area'),
            'inventoryTypes' => ['resale_product', 'ingredient', 'raw_material', 'packaging', 'consumable', 'equipment', 'non_stock_expense'],
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['search', 'category', 'location', 'stock', 'inventory_type', 'station', 'storage_area']),
            'currency' => $business->currency,
        ]);
    }

    public function createAdjustment(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Inventory/Adjust', [
            'products' => $business->products()->with(['variants', 'inventoryBalances'])->orderBy('name')->get()->map(fn ($product) => [
                'id' => $product->getKey(),
                'name' => $product->name,
                'sku' => $product->sku,
                'has_variations' => $product->has_variations,
                'variants' => $product->variants->map(fn ($variant) => ['id' => $variant->getKey(), 'name' => $variant->name, 'sku' => $variant->sku]),
                'balances' => $product->inventoryBalances->map(fn ($balance) => [
                    'location_id' => $balance->location_id,
                    'product_variant_id' => $balance->product_variant_id,
                    'quantity' => $balance->quantity,
                ])->values(),
            ]),
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'selectedProductId' => $request->integer('product') ?: null,
        ]);
    }

    public function storeAdjustment(Request $request, CurrentBusiness $currentBusiness, InventoryService $inventory): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())],
            'adjustment_type' => ['required', Rule::in(['add', 'deduct', 'replace', 'damage', 'loss', 'return', 'supplier_restock'])],
            'quantity' => ['required', 'numeric', 'min:0', 'max:99999999999.999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $product = $business->products()->findOrFail($validated['product_id']);
        $location = $business->locations()->findOrFail($validated['location_id']);
        $variant = filled($validated['product_variant_id'] ?? null)
            ? $product->variants()->findOrFail($validated['product_variant_id'])
            : null;
        $type = $validated['adjustment_type'];
        $mode = match ($type) {
            'damage', 'loss', 'deduct' => 'deduct',
            'replace' => 'replace',
            default => 'add',
        };

        $inventory->adjust(
            $business,
            $product,
            $location,
            $variant,
            $mode,
            (float) $validated['quantity'],
            $type,
            $validated['reason'],
            $request->user(),
        );

        return redirect()->route('inventory.history', ['product' => $product->getKey()])->with('success', 'Stock adjusted and movement recorded.');
    }

    public function history(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $query = InventoryMovement::where('business_id', $business->getKey())
            ->with(['product', 'variant', 'location', 'user'])
            ->when($request->filled('product'), fn ($query) => $query->where('product_id', $request->integer('product')))
            ->when($request->filled('location'), fn ($query) => $query->where('location_id', $request->integer('location')))
            ->when($request->filled('type'), fn ($query) => $query->where('movement_type', $request->string('type')))
            ->latest();

        return Inertia::render('Inventory/History', [
            'movements' => $query->paginate(25)->withQueryString(),
            'products' => $business->products()->orderBy('name')->get(['id', 'name']),
            'locations' => $business->locations()->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['product', 'location', 'type']),
        ]);
    }
}
