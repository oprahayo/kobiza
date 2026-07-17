<?php

namespace App\Http\Controllers;

use App\Models\InventoryBalance;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockOperationsController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $balances = InventoryBalance::where('business_id', $business->getKey())->with(['product.images', 'variant', 'location'])->whereHas('product', fn ($q) => $q->whereNull('deleted_at'))->whereColumn('quantity', '<=', 'low_stock_threshold')->orderBy('quantity')->get()->map(function ($balance) {
            $target = (float) ($balance->target_stock ?? max((float) $balance->low_stock_threshold * 2, (float) $balance->low_stock_threshold + 1));

            return ['id' => $balance->getKey(), 'product_id' => $balance->product_id, 'variant_id' => $balance->product_variant_id, 'product' => $balance->product?->name, 'variant' => $balance->variant?->name, 'location' => $balance->location?->name, 'quantity' => (float) $balance->quantity, 'threshold' => (float) $balance->low_stock_threshold, 'target' => $target, 'suggested' => max(0, $target - (float) $balance->quantity)];
        });

        return Inertia::render('Inventory/Alerts', ['balances' => $balances, 'locations' => $business->locations()->where('status', 'active')->get(['id', 'name']), 'products' => $business->products()->with('variants:id,product_id,name')->where('track_inventory', true)->orderBy('name')->get(['id', 'name', 'has_variations']), 'currency' => $business->currency]);
    }

    public function target(Request $request, string $balance, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = InventoryBalance::where('business_id', $business->getKey())->findOrFail($balance);
        $validated = $request->validate(['target_stock' => ['required', 'numeric', 'min:0', 'max:99999999999.999']]);
        $old = $item->target_stock;
        $item->update($validated);
        $auditLogger->log('inventory.target_updated', $business, $request->user(), $item, ['target_stock' => $old], $validated);

        return back()->with('success', 'Target stock updated.');
    }

    public function purchase(Request $request, CurrentBusiness $currentBusiness, InventoryService $inventory, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'supplier' => ['nullable', 'string', 'max:160'], 'reference' => ['nullable', 'string', 'max:80'], 'purchased_at' => ['nullable', 'date', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);
        $purchase = DB::transaction(function () use ($business, $validated, $request, $inventory) {
            $total = collect($validated['items'])->sum(fn ($item) => (float) $item['quantity'] * (float) $item['unit_cost']);
            $purchase = $business->stockPurchases()->create(['location_id' => $validated['location_id'], 'supplier' => $validated['supplier'] ?? null, 'reference' => ($validated['reference'] ?? null) ?: 'STK-'.Str::upper(Str::random(10)), 'total_amount' => $total, 'currency' => $business->currency, 'purchased_at' => $validated['purchased_at'] ?? today(), 'notes' => $validated['notes'] ?? null, 'created_by' => $request->user()->getKey()]);
            $location = $business->locations()->findOrFail($validated['location_id']);
            foreach ($validated['items'] as $line) {
                $product = $business->products()->findOrFail($line['product_id']);
                $variant = filled($line['product_variant_id'] ?? null) ? $product->variants()->findOrFail($line['product_variant_id']) : null;
                $lineTotal = round((float) $line['quantity'] * (float) $line['unit_cost'], 2);
                $purchase->items()->create(['business_id' => $business->getKey(), ...$line, 'line_total' => $lineTotal]);
                $inventory->adjust($business, $product, $location, $variant, 'add', (float) $line['quantity'], 'stock_purchase', 'Stock purchase '.$purchase->reference, $request->user(), $purchase);
            }

            return $purchase;
        });
        $auditLogger->log('stock_purchase.recorded', $business, $request->user(), $purchase, newValues: ['reference' => $purchase->reference, 'amount' => $purchase->total_amount]);

        return back()->with('success', 'Stock purchase recorded and inventory updated.');
    }
}
