<?php

namespace App\Http\Controllers;

use App\Mail\OrderConfirmationMail;
use App\Models\Business;
use App\Models\MerchantNotification;
use App\Models\Order;
use App\Models\Product;
use App\Models\QrScanEvent;
use App\Models\ServicePoint;
use App\Models\ShippingRate;
use App\Models\StoreSetting;
use App\Services\ConsentService;
use App\Services\HospitalityOrderService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\SalesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicStoreController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $business = $this->business($token, allowClosed: true);
        $settings = $this->settings($business);
        $servicePoint = $this->currentServicePoint($business);
        $location = $this->storeLocation($business);
        $query = $business->products()->with(['category', 'images', 'inventoryBalances'])
            ->where('status', 'active')->where('store_visible', true)
            ->when($servicePoint, fn ($query) => $query->where(fn ($query) => $query
                ->where('type', 'service')->orWhere('track_inventory', false)->orWhere('allow_out_of_stock', true)
                ->orWhereHas('inventoryBalances', fn ($query) => $query->where('location_id', $location->getKey())->whereRaw('quantity > reserved_quantity'))))
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$request->string('search').'%')->orWhere('short_description', 'like', '%'.$request->string('search').'%')))
            ->when($request->filled('category'), fn ($query) => $query->whereHas('category', fn ($query) => $query->where('slug', $request->string('category'))))
            ->when($request->filled('min_price'), fn ($query) => $query->where('selling_price', '>=', $request->float('min_price')))
            ->when($request->filled('max_price'), fn ($query) => $query->where('selling_price', '<=', $request->float('max_price')));
        match ($request->string('sort')->toString()) {
            'price_low' => $query->orderBy('selling_price'),
            'price_high' => $query->orderByDesc('selling_price'),
            'name' => $query->orderBy('name'),
            default => $query->latest(),
        };

        return Inertia::render('Public/Store', [
            'store' => $this->safeBusiness($business, $settings),
            'products' => $query->paginate(24)->withQueryString()->through(fn (Product $product) => $this->productSummary($product, $location)),
            'categories' => $business->categories()->where('is_active', true)->whereHas('products', fn ($query) => $query->where('status', 'active')->where('store_visible', true))->orderBy('position')->get(['name', 'slug']),
            'filters' => $request->only(['search', 'category', 'min_price', 'max_price', 'sort']),
            'cartCount' => collect(session($this->cartKey($business), []))->sum('quantity'),
        ]);
    }

    public function product(string $token): Response
    {
        $product = Product::with(['business.storeSetting', 'category', 'images', 'variants.inventoryBalances', 'inventoryBalances'])->where('public_token', $token)->firstOrFail();
        $this->assertSellable($product);
        $location = $this->storeLocation($product->business);
        $related = $product->business->products()->with('images')->where('status', 'active')->where('store_visible', true)->whereKeyNot($product->getKey())->when($product->category_id, fn ($query) => $query->where('category_id', $product->category_id))->limit(4)->get();

        return Inertia::render('Public/Product', [
            'store' => $this->safeBusiness($product->business, $this->settings($product->business)),
            'product' => [
                'token' => $product->public_token, 'name' => $product->name,
                'description' => $product->description, 'short_description' => $product->short_description,
                'price' => $product->selling_price, 'compare_price' => $product->compare_at_price,
                'type' => $product->type, 'category' => $product->category?->name,
                'images' => $product->images->map->only(['url', 'alt_text']),
                'available' => $this->available($product, null, $location->getKey()),
                'variants' => $product->variants->where('status', 'active')->map(fn ($variant) => [
                    'id' => $variant->getKey(), 'name' => $variant->name,
                    'price' => $variant->selling_price ?: $product->selling_price,
                    'available' => $this->available($product, $variant->getKey(), $location->getKey()),
                ])->values(),
            ],
            'related' => $related->map(fn ($item) => $this->productSummary($item, $location)),
            'cartCount' => collect(session($this->cartKey($product->business), []))->sum('quantity'),
        ]);
    }

    public function page(string $token, string $slug): Response
    {
        $business = $this->business($token, allowClosed: true);
        $page = $business->storePages()->where('status', 'published')->where('slug', $slug)->firstOrFail();

        return Inertia::render('Public/StorePage', [
            'store' => $this->safeBusiness($business, $this->settings($business)),
            'page' => $page->only(['title', 'slug', 'content']),
            'cartCount' => collect(session($this->cartKey($business), []))->sum('quantity'),
        ]);
    }

    public function scan(Request $request, string $token): RedirectResponse
    {
        $product = Product::with('business.storeSetting')->where('public_token', $token)->firstOrFail();
        $this->assertSellable($product);
        $product->increment('qr_scan_count');
        $event = $this->recordScan($request, $product->business, 'product', $product);
        session([$this->scanKey($product->business, $product) => $event->getKey()]);

        return redirect()->route('public.products.show', $token);
    }

    public function storeScan(Request $request, string $token): RedirectResponse
    {
        $business = $this->business($token, allowClosed: true);
        $event = $this->recordScan($request, $business, 'store', $business);
        session([$this->scanKey($business) => $event->getKey()]);

        return redirect()->route('public.store.show', $token);
    }

    public function add(Request $request, string $token): RedirectResponse
    {
        $product = Product::with(['business.storeSetting', 'variants', 'inventoryBalances'])->where('public_token', $token)->firstOrFail();
        $this->assertSellable($product);
        $validated = $request->validate([
            'variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('product_id', $product->getKey())->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);
        if ($product->has_variations && blank($validated['variant_id'] ?? null)) {
            throw ValidationException::withMessages(['variant_id' => 'Choose a product variation.']);
        }
        $location = $this->storeLocation($product->business);
        $available = $this->available($product, $validated['variant_id'] ?? null, $location->getKey());
        $note = trim((string) ($validated['notes'] ?? ''));
        $key = $product->getKey().':'.($validated['variant_id'] ?? 'base').':'.substr(hash('sha256', $note), 0, 10);
        $cart = session($this->cartKey($product->business), []);
        $newQuantity = (float) ($cart[$key]['quantity'] ?? 0) + (float) $validated['quantity'];
        if (! $product->allow_out_of_stock && $available < $newQuantity) {
            throw ValidationException::withMessages(['quantity' => 'Only '.number_format(max(0, $available), 0).' are available.']);
        }
        $cart[$key] = ['product_id' => $product->getKey(), 'variant_id' => $validated['variant_id'] ?? null, 'quantity' => $newQuantity, 'notes' => $note ?: null];
        session([$this->cartKey($product->business) => $cart]);
        if ($eventId = session($this->scanKey($product->business, $product))) {
            QrScanEvent::where('business_id', $product->business_id)->whereKey($eventId)->update(['added_to_cart_at' => now()]);
        }

        return redirect()->route('public.store.cart', $product->business->public_token)->with('success', 'Product added to cart.');
    }

    public function updateCart(Request $request, string $token): RedirectResponse
    {
        $business = $this->business($token);
        $validated = $request->validate(['key' => ['required', 'string', 'max:80'], 'quantity' => ['required', 'numeric', 'min:0.001', 'max:9999']]);
        $cart = session($this->cartKey($business), []);
        abort_unless(isset($cart[$validated['key']]), 404);
        $cart[$validated['key']]['quantity'] = (float) $validated['quantity'];
        session([$this->cartKey($business) => $cart]);
        $this->cartItems($business);

        return back()->with('success', 'Cart updated.');
    }

    public function removeCart(Request $request, string $token): RedirectResponse
    {
        $business = $this->business($token);
        $validated = $request->validate(['key' => ['required', 'string', 'max:80']]);
        $cart = session($this->cartKey($business), []);
        unset($cart[$validated['key']]);
        session([$this->cartKey($business) => $cart]);

        return back()->with('success', 'Item removed.');
    }

    public function cart(string $token): Response
    {
        $business = $this->business($token);
        $items = $this->cartItems($business);
        $total = collect($items)->sum('line_total');

        return Inertia::render('Public/Cart', [
            'store' => $this->safeBusiness($business, $this->settings($business)),
            'items' => $items, 'total' => $total,
            'whatsappUrl' => $this->whatsappCartUrl($business, $items, $total),
            'cartStorageKey' => $this->cartKey($business),
        ]);
    }

    public function checkoutPage(string $token): Response
    {
        $business = $this->business($token);
        $settings = $this->settings($business);
        $items = $this->cartItems($business);
        abort_unless($items, 404);
        $subtotal = collect($items)->sum('line_total');
        $servicePoint = $this->currentServicePoint($business);

        return Inertia::render('Public/Checkout', [
            'store' => $this->safeBusiness($business, $settings), 'items' => $items, 'subtotal' => $subtotal,
            'hasPhysical' => ! $servicePoint && collect($items)->contains('requires_shipping', true),
            'servicePoint' => $this->safeServicePoint($servicePoint),
            'shippingRates' => $settings->delivery_enabled ? $business->shippingRates()->where('status', 'active')->get()->map(fn ($rate) => [...$rate->toArray(), 'calculated_rate' => $this->shippingAmount($rate, $subtotal)]) : [],
            'pickupLocations' => $settings->pickup_enabled ? $business->locations()->where('status', 'active')->where('allows_pickup', true)->get(['id', 'name', 'address', 'city', 'state', 'pickup_hours', 'pickup_instructions']) : [],
            'paymentMethods' => collect([
                'paystack' => $settings->paystack_enabled,
                'bank_transfer' => $settings->bank_transfer_enabled,
                'pay_at_pickup' => $settings->pay_at_pickup_enabled && $settings->pickup_enabled,
                'cash_on_delivery' => $settings->cash_on_delivery_enabled && $settings->delivery_enabled,
                'pay_later' => (bool) ($servicePoint && $business->hospitalityProfile?->allow_pay_later),
            ])->filter()->keys()->values(),
            'checkoutToken' => (string) Str::uuid(),
            'cartStorageKey' => $this->cartKey($business),
            'marketingToken' => session('kobiza.marketing_token'),
            'referralCode' => session('kobiza.referral_code'),
        ]);
    }

    public function checkout(Request $request, string $token, SalesService $sales, InvoiceService $invoices, PaymentService $payments, HospitalityOrderService $hospitality, ConsentService $consents): RedirectResponse
    {
        $business = $this->business($token);
        $settings = $this->settings($business);
        if ($request->filled('checkout_token')) {
            $request->validate(['checkout_token' => ['uuid']]);
            if ($existing = $business->orders()->where('client_reference', $request->string('checkout_token'))->first()) {
                return redirect()->route('public.orders.confirmation', $existing->public_token);
            }
        }
        $items = $this->cartItems($business);
        if (! $items) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }
        $servicePoint = $this->currentServicePoint($business);
        $hasPhysical = ! $servicePoint && collect($items)->contains('requires_shipping', true);
        $legacyCandidate = ! $request->filled('checkout_token') && ! $request->filled('payment_method');
        $validated = $request->validate([
            'checkout_token' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'fulfilment_method' => [$hasPhysical && ! $legacyCandidate ? 'required' : 'nullable', Rule::in(['delivery', 'pickup', 'digital', 'dine_in'])],
            'shipping_rate_id' => ['nullable', 'integer'],
            'pickup_location_id' => ['nullable', 'integer'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'delivery_note' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', Rule::in(['paystack', 'bank_transfer', 'pay_at_pickup', 'cash_on_delivery', 'pay_later'])],
            'payment_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'coupon_code' => ['nullable', 'string', 'max:80'],
            'marketing_token' => ['nullable', 'string', 'max:80'],
            'referral_code' => ['nullable', 'string', 'max:40'],
            'promotional_consent' => ['nullable', 'boolean'],
        ]);
        $legacy = blank($validated['checkout_token'] ?? null) && blank($validated['payment_method'] ?? null);
        $clientReference = $validated['checkout_token'] ?? null;
        if ($clientReference && ($existing = $business->orders()->where('client_reference', $clientReference)->first())) {
            return redirect()->route('public.orders.confirmation', $existing->public_token);
        }
        $method = $servicePoint ? 'dine_in' : ($legacy ? 'digital' : ($hasPhysical ? ($validated['fulfilment_method'] ?? null) : 'digital'));
        if ($method === 'delivery' && (! $settings->delivery_enabled || blank($validated['address'] ?? null) || blank($validated['city'] ?? null) || blank($validated['state'] ?? null))) {
            throw ValidationException::withMessages(['address' => 'Enter the delivery address, city and state.']);
        }
        if ($method === 'pickup' && ! $settings->pickup_enabled) {
            throw ValidationException::withMessages(['fulfilment_method' => 'Store pickup is not available.']);
        }
        $subtotal = collect($items)->sum('line_total');
        $shippingRate = null;
        $shipping = 0;
        if ($method === 'delivery') {
            $shippingRate = $business->shippingRates()->where('status', 'active')->find($validated['shipping_rate_id'] ?? 0);
            if (! $shippingRate || ! $this->rateApplies($shippingRate, $validated['state'] ?? '', $validated['city'] ?? '')) {
                throw ValidationException::withMessages(['shipping_rate_id' => 'Choose a delivery option available for this address.']);
            }
            $shipping = $this->shippingAmount($shippingRate, $subtotal);
        }
        $pickup = null;
        if ($method === 'pickup') {
            $pickup = $business->locations()->where('status', 'active')->where('allows_pickup', true)->find($validated['pickup_location_id'] ?? 0);
            if (! $pickup) {
                throw ValidationException::withMessages(['pickup_location_id' => 'Choose an available pickup location.']);
            }
        }
        $allowedPayments = collect(['paystack' => $settings->paystack_enabled, 'bank_transfer' => $settings->bank_transfer_enabled, 'pay_at_pickup' => $settings->pay_at_pickup_enabled && $method === 'pickup', 'cash_on_delivery' => $settings->cash_on_delivery_enabled && $method === 'delivery', 'pay_later' => $servicePoint && $business->hospitalityProfile?->allow_pay_later])->filter()->keys();
        $paymentMethod = $validated['payment_method'] ?? ($legacy ? null : $allowedPayments->first());
        if (! $legacy && (! $paymentMethod || ! $allowedPayments->contains($paymentMethod))) {
            throw ValidationException::withMessages(['payment_method' => 'Choose an available payment method.']);
        }

        [$customer, $order, $invoice] = DB::transaction(function () use ($business, $settings, $validated, $items, $sales, $invoices, $shipping, $shippingRate, $pickup, $method, $paymentMethod, $clientReference, $consents, $request) {
            $identity = filled($validated['email'] ?? null) ? ['email' => Str::lower($validated['email'])] : ['phone' => $validated['phone']];
            $customer = $business->customers()->firstOrCreate($identity, ['type' => 'individual', 'name' => $validated['name'], 'currency' => $business->currency, 'status' => 'active']);
            $customer->update(['name' => $validated['name'], 'phone' => $validated['phone'] ?? $customer->phone, 'email' => filled($validated['email'] ?? null) ? Str::lower($validated['email']) : $customer->email]);
            if (filled($validated['email'] ?? null)) {
                $consents->record($business, $customer, 'transactional', 'email', true, 'store_checkout', $request->ip());
                if ($validated['promotional_consent'] ?? false) {
                    $consents->record($business, $customer, 'promotional', 'email', true, 'store_checkout', $request->ip());
                }
            }
            if (filled($validated['phone'] ?? null)) {
                $consents->record($business, $customer, 'transactional', 'sms', true, 'store_checkout', $request->ip());
                if ($validated['promotional_consent'] ?? false) {
                    $consents->record($business, $customer, 'promotional', 'sms', true, 'store_checkout', $request->ip());
                }
            }
            if ($method === 'delivery') {
                $customer->addresses()->create(['business_id' => $business->getKey(), 'type' => 'shipping', 'label' => 'Checkout address', 'address_line_1' => $validated['address'], 'city' => $validated['city'], 'state' => $validated['state'], 'country' => $business->country, 'is_default' => false]);
            }
            $location = $this->storeLocation($business);
            $order = $sales->createManualOrder($business, null, [
                'channel' => 'store', 'customer_id' => $customer->getKey(), 'location_id' => $location->getKey(),
                'shipping_total' => $shipping, 'customer_note' => $validated['delivery_note'] ?? null,
                'client_reference' => $clientReference, 'reservation_minutes' => $settings->reservation_minutes,
                'payment_method' => $paymentMethod,
                'coupon_code' => $validated['coupon_code'] ?? null,
                'promotion_attempt_token' => 'checkout-'.($clientReference ?: Str::uuid()),
                'marketing_token' => $validated['marketing_token'] ?? null,
                'referral_code' => $validated['referral_code'] ?? null,
                'items' => collect($items)->map(fn ($item) => ['product_id' => $item['product_id'], 'product_variant_id' => $item['variant_id'], 'quantity' => $item['quantity'], 'unit_price' => $item['unit_price'], 'discount' => 0, 'tax_rate' => $item['tax_rate'], 'description' => $item['description']])->all(),
            ]);
            $order->fulfilment()->create([
                'business_id' => $business->getKey(), 'shipping_rate_id' => $shippingRate?->getKey(), 'pickup_location_id' => $pickup?->getKey(),
                'method' => $method, 'status' => in_array($method, ['digital', 'dine_in'], true) ? 'not_required' : 'pending',
                'recipient_name' => $validated['name'], 'recipient_phone' => $validated['phone'] ?? null,
                'address_line' => $method === 'delivery' ? $validated['address'] : null, 'city' => $method === 'delivery' ? $validated['city'] : null,
                'state' => $method === 'delivery' ? $validated['state'] : null, 'country' => $business->country,
                'instructions' => $validated['delivery_note'] ?? $pickup?->pickup_instructions,
            ]);
            $invoice = $invoices->createFromOrder($business, $order);

            return [$customer, $order, $invoice];
        });

        if ($servicePoint) {
            $hospitality->attachOrder($business, $order, $servicePoint, $customer, (string) $paymentMethod);
            $order->refresh();
        }

        if (! $legacy && $paymentMethod && $paymentMethod !== 'pay_later') {
            $proofPath = $request->file('payment_proof')?->store('payment-proofs/'.$business->getKey(), 'local');
            $status = $paymentMethod === 'bank_transfer' && $proofPath ? 'under_review' : 'pending';
            $payments->record($business, $invoice, null, ['amount' => $invoice->balance_total, 'method' => $paymentMethod, 'provider' => $paymentMethod === 'paystack' ? 'paystack' : null, 'status' => $status, 'proof_path' => $proofPath, 'payment_date' => now(), 'notes' => $status === 'under_review' ? 'Customer uploaded transfer proof at checkout.' : null]);
        }
        MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'new_order', 'title' => $servicePoint ? 'New hospitality order' : 'New online order', 'message' => $servicePoint ? "{$order->order_number} was placed from {$servicePoint->code}." : "{$order->order_number} was placed through your store.", 'data' => ['order_id' => $order->getKey(), 'order_number' => $order->order_number, 'service_point' => $servicePoint?->code]]);
        if ($request->hasFile('payment_proof')) {
            MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'payment_proof_uploaded', 'title' => 'Payment proof needs review', 'message' => "{$order->order_number} has a transfer proof awaiting approval.", 'data' => ['order_id' => $order->getKey(), 'order_number' => $order->order_number]]);
        }
        if ($customer->email) {
            try {
                Mail::to($customer->email)->send(new OrderConfirmationMail($order->loadMissing('business')));
            } catch (\Throwable $error) {
                report($error);
            }
        }
        $scannedProducts = $business->products()->whereIn('id', collect($items)->pluck('product_id')->all())->get();
        $scanIds = $scannedProducts->map(fn (Product $product) => session($this->scanKey($business, $product)))
            ->push(session($this->scanKey($business)))->filter(fn ($value) => is_numeric($value));
        QrScanEvent::where('business_id', $business->getKey())->whereNull('order_id')->where(function ($query) use ($scanIds) {
            $query->where('session_token', hash('sha256', session()->getId()));
            if ($scanIds->isNotEmpty()) {
                $query->orWhereIn('id', $scanIds->all());
            }
        })->update(['order_id' => $order->getKey()]);
        session()->forget($this->cartKey($business));

        return $legacy ? redirect()->route('public.invoices.show', $invoice->public_token) : redirect()->route('public.orders.confirmation', $order->public_token);
    }

    public function confirmation(string $token): Response
    {
        $order = Order::with(['customer', 'invoice.allocations.payment.receipt', 'items', 'fulfilment.pickupLocation', 'business.storeSetting', 'servicePoint.area', 'tableSession'])->where('public_token', $token)->firstOrFail();
        abort_if($order->business->status !== 'active', 404);

        return Inertia::render('Public/OrderConfirmation', [
            'store' => $this->safeBusiness($order->business, $this->settings($order->business)),
            'order' => $this->safeOrder($order),
            'invoiceToken' => $order->invoice?->public_token,
            'receiptToken' => $order->invoice?->allocations->sortByDesc('id')->first()?->payment?->receipt?->public_token,
        ]);
    }

    public function tracking(): Response
    {
        return Inertia::render('Public/OrderTracking', ['order' => null, 'store' => null]);
    }

    public function findTracking(Request $request): RedirectResponse
    {
        $validated = $request->validate(['order_number' => ['required', 'string', 'max:80'], 'contact' => ['required', 'string', 'max:255']]);
        $contact = Str::lower(trim($validated['contact']));
        $order = Order::with('customer')->where('order_number', trim($validated['order_number']))->whereHas('customer', fn ($query) => $query->whereRaw('LOWER(email) = ?', [$contact])->orWhere('phone', $validated['contact']))->first();
        if (! $order) {
            throw ValidationException::withMessages(['order_number' => 'We could not match that order and contact detail.']);
        }

        return redirect()->route('public.orders.track.show', $order->public_token);
    }

    public function showTracking(string $token): Response
    {
        $order = Order::with(['business.storeSetting', 'items', 'fulfilment.pickupLocation', 'statusHistory', 'servicePoint.area', 'tableSession'])->where('public_token', $token)->firstOrFail();
        abort_if($order->business->status !== 'active', 404);

        return Inertia::render('Public/OrderTracking', ['store' => $this->safeBusiness($order->business, $this->settings($order->business)), 'order' => $this->safeOrder($order)]);
    }

    private function business(string $token, bool $allowClosed = false): Business
    {
        $business = Business::with('storeSetting')->where('public_token', $token)->where('status', 'active')->firstOrFail();
        $status = $this->settings($business)->status;
        abort_if($status === 'draft' || (! $allowClosed && in_array($status, ['closed', 'unavailable'], true)), 404);

        return $business;
    }

    private function settings(Business $business): StoreSetting
    {
        $settings = $business->storeSetting()->firstOrCreate([], ['name' => $business->name, 'status' => 'published', 'theme' => 'essential', 'brand_color' => '#FE6207', 'whatsapp' => $business->whatsapp, 'online_only' => false, 'delivery_enabled' => false, 'pickup_enabled' => true, 'paystack_enabled' => true, 'bank_transfer_enabled' => true, 'pay_at_pickup_enabled' => false, 'cash_on_delivery_enabled' => false, 'reservation_minutes' => 30, 'homepage_sections' => ['search', 'categories', 'catalogue', 'store_info'], 'policies' => ['delivery' => 'Delivery timing and charges are confirmed at checkout.', 'returns' => 'Contact the merchant before returning an item.', 'privacy' => 'Customer details are used only to process orders.', 'terms' => 'Orders are subject to availability and payment confirmation.']]);
        foreach ([
            'delivery' => ['Delivery Policy', $settings->policies['delivery'] ?? 'Delivery timing and charges are confirmed at checkout.'],
            'returns' => ['Returns Policy', $settings->policies['returns'] ?? 'Contact the merchant before returning an item.'],
            'privacy' => ['Privacy Policy', $settings->policies['privacy'] ?? 'Customer details are used only to process orders.'],
            'terms' => ['Terms and Conditions', $settings->policies['terms'] ?? 'Orders are subject to availability and payment confirmation.'],
        ] as $slug => [$title, $content]) {
            $business->storePages()->firstOrCreate(['slug' => $slug], ['title' => $title, 'content' => $content, 'status' => 'published']);
        }
        $business->setRelation('storeSetting', $settings);

        return $settings;
    }

    private function assertSellable(Product $product): void
    {
        $settings = $product->business?->storeSetting ?: ($product->business ? $this->settings($product->business) : null);
        abort_unless($product->business?->status === 'active' && $settings?->status === 'published' && $product->status === 'active' && $product->store_visible && ! $product->trashed(), 404);
    }

    private function storeLocation(Business $business)
    {
        return $business->locations()->where('status', 'active')->orderByDesc('is_shipping_origin')->orderByDesc('is_default_pos')->firstOrFail();
    }

    private function available(Product $product, ?int $variantId, int $locationId): float
    {
        if ($product->type === 'service' || ! $product->track_inventory || $product->allow_out_of_stock) {
            return 999999;
        }

        return (float) $product->inventoryBalances->where('location_id', $locationId)
            ->when($variantId, fn ($balances) => $balances->where('product_variant_id', $variantId), fn ($balances) => $balances->whereNull('product_variant_id'))
            ->sum(fn ($balance) => (float) $balance->quantity - (float) $balance->reserved_quantity);
    }

    private function cartItems(Business $business): array
    {
        $location = $this->storeLocation($business);
        $cart = session($this->cartKey($business), []);
        $clean = [];
        $items = collect($cart)->map(function ($line, $key) use ($business, $location, &$clean) {
            $product = $business->products()->with(['images', 'variants', 'inventoryBalances'])->where('status', 'active')->where('store_visible', true)->find($line['product_id']);
            if (! $product) {
                return null;
            }
            $variant = $line['variant_id'] ? $product->variants->firstWhere('id', $line['variant_id']) : null;
            if ($product->has_variations && ! $variant) {
                return null;
            }
            $quantity = (float) $line['quantity'];
            $available = $this->available($product, $variant?->getKey(), $location->getKey());
            if (! $product->allow_out_of_stock && $available < $quantity) {
                throw ValidationException::withMessages(['cart' => "{$product->name} now has only ".number_format(max(0, $available), 0).' available. Update your cart to continue.']);
            }
            $clean[$key] = $line;
            $price = (float) ($variant?->selling_price ?: $product->selling_price);

            return ['key' => $key, 'product_id' => $product->getKey(), 'product_token' => $product->public_token, 'variant_id' => $variant?->getKey(), 'name' => $product->name.($variant ? ' · '.$variant->name : ''), 'description' => $line['notes'] ?? null, 'image_url' => $product->images->first()?->url, 'quantity' => $quantity, 'unit_price' => $price, 'tax_rate' => (float) ($product->tax_rate ?? 0), 'line_total' => round($price * $quantity, 2), 'available' => $available, 'requires_shipping' => $product->type === 'physical'];
        })->filter()->values()->all();
        if (count($clean) !== count($cart)) {
            session([$this->cartKey($business) => $clean]);
        }

        return $items;
    }

    private function productSummary(Product $product, $location): array
    {
        return ['token' => $product->public_token, 'name' => $product->name, 'price' => $product->selling_price, 'compare_price' => $product->compare_at_price, 'category' => $product->category?->name, 'image_url' => $product->images->first()?->url, 'available' => $product->allow_out_of_stock || $product->type === 'service' || $this->available($product, null, $location->getKey()) > 0 || $product->has_variations];
    }

    private function safeBusiness(Business $business, StoreSetting $settings): array
    {
        $configuredSections = collect($settings->homepage_sections);
        $homepageSections = $configuredSections->isEmpty() || $configuredSections->contains(fn ($section) => ! in_array($section, ['search', 'categories', 'catalogue', 'store_info'], true))
            ? ['search', 'categories', 'catalogue', 'store_info']
            : $configuredSections->values()->all();

        return [
            'public_token' => $business->public_token,
            'name' => $settings->name,
            'description' => $business->description,
            'currency' => $business->currency,
            'phone' => $business->phone,
            'whatsapp' => $settings->whatsapp,
            'logo_url' => $business->logo_path ? Storage::disk('public')->url($business->logo_path) : null,
            'cover_url' => $business->cover_path ? Storage::disk('public')->url($business->cover_path) : null,
            'status' => $settings->status,
            'theme' => $settings->theme,
            'brand_color' => $settings->brand_color,
            'announcement' => $settings->announcement,
            'product_card_style' => $settings->product_card_style,
            'homepage_sections' => $homepageSections,
            'address' => $settings->online_only ? null : $settings->address,
            'online_only' => $settings->online_only,
            'policies' => $settings->policies,
            'pages' => $business->storePages()->where('status', 'published')->get(['title', 'slug']),
            'hospitality' => $business->hospitalityProfile?->enabled ? ['enabled' => true, 'template' => $business->hospitalityProfile->template, 'opening_hours' => $business->hospitalityProfile->opening_hours] : null,
            'service_point' => $this->safeServicePoint($this->currentServicePoint($business)),
        ];
    }

    private function safeOrder(Order $order): array
    {
        return ['token' => $order->public_token, 'order_number' => $order->order_number, 'currency' => $order->currency, 'grand_total' => $order->grand_total, 'paid_total' => $order->paid_total, 'balance_total' => $order->balance_total, 'payment_status' => $order->payment_status, 'payment_method' => $order->payment_method, 'status' => $order->hospitality_status ?: $order->status, 'core_status' => $order->status, 'hospitality_status' => $order->hospitality_status, 'fulfilment_status' => $order->fulfilment_status, 'reservation_expires_at' => $order->reservation_expires_at?->toISOString(), 'created_at' => $order->created_at?->toISOString(), 'items' => $order->items->map->only(['item_name', 'description', 'quantity', 'line_total']), 'service_point' => $this->safeServicePoint($order->servicePoint), 'table_session' => $order->tableSession?->only(['public_token', 'guest_count', 'status', 'subtotal', 'paid_total', 'balance_total', 'opened_at']), 'fulfilment' => $order->fulfilment ? ['method' => $order->fulfilment->method, 'status' => $order->fulfilment->status, 'tracking_number' => $order->fulfilment->tracking_number, 'shipping_provider' => $order->fulfilment->shipping_provider, 'pickup_location' => $order->fulfilment->pickupLocation?->only(['name', 'address', 'city', 'state', 'pickup_hours', 'pickup_instructions'])] : null, 'timeline' => $order->statusHistory?->map(fn ($item) => ['status' => $item->new_status, 'note' => $item->note, 'at' => $item->created_at?->toISOString()]) ?? []];
    }

    private function currentServicePoint(Business $business): ?ServicePoint
    {
        $data = session('kobiza.hospitality.'.$business->public_token);
        if (! is_array($data) || ! isset($data['service_point_id']) || ! $business->hospitalityProfile?->enabled) {
            return null;
        }

        return $business->servicePoints()->with(['area:id,name', 'location:id,name'])->where('status', '!=', 'inactive')->find($data['service_point_id']);
    }

    private function safeServicePoint(?ServicePoint $point): ?array
    {
        return $point ? ['code' => $point->code, 'name' => $point->name, 'type' => $point->type, 'capacity' => $point->capacity, 'area' => $point->area?->name, 'location' => $point->location?->name] : null;
    }

    private function rateApplies(ShippingRate $rate, string $state, string $city): bool
    {
        return match ($rate->type) {
            'state' => Str::lower($rate->state) === Str::lower(trim($state)), 'city' => Str::lower($rate->city) === Str::lower(trim($city)) && (! $rate->state || Str::lower($rate->state) === Str::lower(trim($state))), default => true
        };
    }

    private function shippingAmount(ShippingRate $rate, float $subtotal): float
    {
        return $rate->type === 'free' || ($rate->free_shipping_threshold !== null && $subtotal >= (float) $rate->free_shipping_threshold) ? 0 : (float) $rate->rate;
    }

    private function recordScan(Request $request, Business $business, string $type, $model): QrScanEvent
    {
        $agent = Str::lower((string) $request->userAgent());
        $device = str_contains($agent, 'mobile') ? 'phone' : (str_contains($agent, 'tablet') || str_contains($agent, 'ipad') ? 'tablet' : 'desktop');
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        return QrScanEvent::create(['business_id' => $business->getKey(), 'qr_type' => $type, 'scannable_type' => $model->getMorphClass(), 'scannable_id' => $model->getKey(), 'session_token' => hash('sha256', session()->getId()), 'referrer_host' => is_string($host) ? Str::limit($host, 255, '') : null, 'device_category' => $device]);
    }

    private function whatsappCartUrl(Business $business, array $items, float $total): ?string
    {
        $number = preg_replace('/\D+/', '', (string) $this->settings($business)->whatsapp);
        if (! $number) {
            return null;
        }
        $lines = collect($items)->map(fn ($item) => "{$item['name']} × ".number_format($item['quantity'], 0))->implode("\n");

        return 'https://wa.me/'.$number.'?text='.rawurlencode("Hello, I want to order:\n{$lines}\nTotal: {$business->currency} ".number_format($total, 2)."\n".route('public.store.cart', $business->public_token));
    }

    private function cartKey(Business $business): string
    {
        return 'kobiza.cart.'.$business->public_token;
    }

    private function scanKey(Business $business, ?Product $product = null): string
    {
        return 'kobiza.scan.'.$business->public_token.'.'.($product?->public_token ?? 'store');
    }
}
