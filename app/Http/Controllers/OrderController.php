<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\SalesService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $orders = $business->orders()->with(['customer:id,name,company_name', 'location:id,name'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%'.$request->string('search').'%';
                $query->where(fn ($query) => $query->where('order_number', 'like', $search)->orWhereHas('customer', fn ($query) => $query->where('name', 'like', $search)->orWhere('company_name', 'like', $search)));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('payment'), fn ($query) => $query->where('payment_status', $request->string('payment')))
            ->when($request->filled('location'), fn ($query) => $query->where('location_id', $request->integer('location')))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Orders/Index', ['orders' => $orders, 'locations' => $business->locations()->get(['id', 'name']), 'filters' => $request->only(['search', 'status', 'payment', 'location']), 'currency' => $business->currency]);
    }

    public function create(Request $request, CurrentBusiness $currentBusiness): Response
    {
        return $this->form($request, $currentBusiness, 'manual');
    }

    public function pos(Request $request, CurrentBusiness $currentBusiness): Response
    {
        return $this->form($request, $currentBusiness, 'pos');
    }

    private function form(Request $request, CurrentBusiness $currentBusiness, string $mode): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Orders/Create', [
            'customers' => $business->customers()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'company_name', 'phone']),
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'products' => $business->products()->with(['variants', 'inventoryBalances'])->where('status', 'active')->orderBy('name')->get()->map(fn (Product $product) => [
                'id' => $product->getKey(), 'name' => $product->name, 'sku' => $product->sku, 'type' => $product->type,
                'selling_price' => $product->selling_price, 'tax_rate' => $product->tax_rate, 'has_variations' => $product->has_variations, 'barcode' => $product->barcode,
                'variants' => $product->variants->map(fn ($variant) => ['id' => $variant->getKey(), 'name' => $variant->name, 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'selling_price' => $variant->selling_price]),
                'balances' => $product->inventoryBalances->map(fn ($balance) => ['location_id' => $balance->location_id, 'product_variant_id' => $balance->product_variant_id, 'quantity' => $balance->quantity, 'reserved_quantity' => $balance->reserved_quantity]),
            ]),
            'currency' => $business->currency,
            'selectedCustomerId' => $request->integer('customer') ?: null,
            'mode' => $mode,
            'businessId' => $business->getKey(),
        ]);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, SalesService $sales): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())],
            'shipping_total' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'channel' => ['nullable', Rule::in(['manual', 'pos'])],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.discount' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
        ]);
        $order = $sales->createManualOrder($business, $request->user(), $validated);

        return redirect()->route('orders.show', $order)->with('success', 'Order created and stock reserved.');
    }

    public function show(string $order, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->with(['customer.addresses', 'location', 'items.product.images', 'items.variant', 'statusHistory.user', 'creator', 'invoice.allocations.payment.receipt', 'fulfilment.shippingRate', 'fulfilment.pickupLocation', 'payments'])->findOrFail($order);

        return Inertia::render('Orders/Show', ['order' => $item, 'currency' => $business->currency]);
    }

    public function status(Request $request, string $order, CurrentBusiness $currentBusiness, SalesService $sales): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->findOrFail($order);
        $validated = $request->validate(['status' => ['required', Rule::in(['confirmed', 'processing', 'ready_for_pickup', 'shipped', 'delivered', 'completed'])], 'note' => ['nullable', 'string', 'max:500']]);
        $sales->transition($business, $item, $request->user(), $validated['status'], $validated['note'] ?? null);

        if ($item->fulfilment) {
            $fields = ['status' => match ($validated['status']) {
                'ready_for_pickup' => 'ready_for_pickup', 'shipped' => 'shipped', 'delivered' => 'delivered', 'completed' => 'fulfilled', default => $item->fulfilment->status
            }];
            if ($validated['status'] === 'shipped') {
                $fields['shipped_at'] = now();
            }
            if ($validated['status'] === 'delivered') {
                $fields['delivered_at'] = now();
            }
            $item->fulfilment->update($fields);
        }

        return back()->with('success', 'Order status updated.');
    }

    public function fulfilment(Request $request, string $order, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->with('fulfilment')->findOrFail($order);
        abort_unless($item->fulfilment, 404);
        $validated = $request->validate([
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'shipping_provider' => ['nullable', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:500'],
        ]);
        $old = $item->fulfilment->only(array_keys($validated));
        $item->fulfilment->update($validated);
        app(AuditLogger::class)->log('order.fulfilment_updated', $business, $request->user(), $item->fulfilment, $old, $validated);

        return back()->with('success', 'Delivery details saved.');
    }

    public function cancel(Request $request, string $order, CurrentBusiness $currentBusiness, SalesService $sales): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->findOrFail($order);
        $validated = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $sales->transition($business, $item, $request->user(), 'cancelled', $validated['note']);

        return back()->with('success', 'Order cancelled and reserved stock released.');
    }
}
