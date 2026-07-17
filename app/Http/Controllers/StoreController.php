<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\ProductImageProcessor;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StoreController extends Controller
{
    public function edit(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $settings = $business->storeSetting()->firstOrCreate([], $this->defaults($business));
        $configuredSections = collect($settings->homepage_sections);
        if ($configuredSections->isEmpty() || $configuredSections->contains(fn ($section) => ! in_array($section, ['search', 'categories', 'catalogue', 'store_info'], true))) {
            $settings->update(['homepage_sections' => ['search', 'categories', 'catalogue', 'store_info']]);
        }
        $this->ensureDefaultPages($business, $settings->policies ?? []);

        return Inertia::render('Store/Edit', [
            'store' => [
                ...$settings->toArray(),
                'description' => $business->description,
                'public_url' => route('public.store.show', $business->public_token),
                'store_qr_url' => route('codes.store.qr'),
                'logo_path' => $business->logo_path,
                'cover_path' => $business->cover_path,
            ],
            'shippingRates' => $business->shippingRates()->get(),
            'pickupLocations' => $business->locations()->where('status', 'active')->get(['id', 'name', 'address', 'city', 'state', 'allows_pickup', 'pickup_hours', 'pickup_instructions']),
            'themes' => [
                ['code' => 'essential', 'name' => 'Essential', 'description' => 'Clean and focused for any business.'],
                ['code' => 'boutique', 'name' => 'Boutique', 'description' => 'Editorial product presentation.'],
                ['code' => 'market', 'name' => 'Market', 'description' => 'Dense catalogue for larger ranges.'],
                ['code' => 'services', 'name' => 'Services', 'description' => 'Simple service-first storefront.'],
                ['code' => 'restaurant', 'name' => 'Kobiza Restaurant', 'description' => 'Menu-first ordering for restaurants.'],
                ['code' => 'bar_lounge', 'name' => 'Kobiza Bar & Lounge', 'description' => 'Bold drinks and lounge presentation.'],
                ['code' => 'club', 'name' => 'Kobiza Club', 'description' => 'High-contrast club and VIP ordering.'],
                ['code' => 'cafe', 'name' => 'Kobiza Café', 'description' => 'Warm, compact café menu.'],
            ],
        ]);
    }

    public function update(Request $request, CurrentBusiness $currentBusiness, ProductImageProcessor $images, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $settings = $business->storeSetting()->firstOrCreate([], $this->defaults($business));
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'online_only' => ['required', 'boolean'],
            'delivery_enabled' => ['required', 'boolean'],
            'pickup_enabled' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['draft', 'published', 'closed', 'unavailable'])],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'theme' => ['nullable', Rule::in(['essential', 'boutique', 'market', 'services', 'restaurant', 'bar_lounge', 'club', 'cafe'])],
            'brand_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'announcement' => ['nullable', 'string', 'max:180'],
            'product_card_style' => ['nullable', Rule::in(['standard', 'compact', 'editorial'])],
            'paystack_enabled' => ['nullable', 'boolean'],
            'bank_transfer_enabled' => ['nullable', 'boolean'],
            'pay_at_pickup_enabled' => ['nullable', 'boolean'],
            'cash_on_delivery_enabled' => ['nullable', 'boolean'],
            'reservation_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'homepage_sections' => ['nullable', 'array', 'max:4'],
            'homepage_sections.*' => [Rule::in(['search', 'categories', 'catalogue', 'store_info'])],
        ]);

        $old = $settings->toArray();
        $settings->update(collect($validated)->except(['description', 'logo', 'cover'])->all());
        $businessChanges = ['name' => $validated['name'], 'description' => $validated['description'] ?? null, 'whatsapp' => $validated['whatsapp'] ?? null];
        if ($request->hasFile('logo')) {
            $businessChanges['logo_path'] = $images->store($request->file('logo'), $business->getKey());
        }
        if ($request->hasFile('cover')) {
            $businessChanges['cover_path'] = $images->store($request->file('cover'), $business->getKey());
        }
        $business->update($businessChanges);
        $this->ensureDefaultPages($business, $settings->policies ?? []);
        $auditLogger->log('store.updated', $business, $request->user(), $settings, $old, $settings->fresh()->toArray());

        return back()->with('success', $settings->status === 'published' ? 'Store saved and published.' : 'Store settings saved.');
    }

    public function storeShippingRate(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['flat', 'free', 'state', 'city', 'zone'])],
            'country' => ['nullable', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:120', 'required_if:type,state'],
            'city' => ['nullable', 'string', 'max:120', 'required_if:type,city'],
            'zone_name' => ['nullable', 'string', 'max:120', 'required_if:type,zone'],
            'rate' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'free_shipping_threshold' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'estimated_delivery' => ['nullable', 'string', 'max:120'],
        ]);
        $rate = $business->shippingRates()->create([...$validated, 'position' => (int) $business->shippingRates()->max('position') + 1, 'status' => 'active']);
        $auditLogger->log('shipping_rate.created', $business, $request->user(), $rate, newValues: $rate->toArray());

        return back()->with('success', 'Delivery option added.');
    }

    public function destroyShippingRate(Request $request, string $rate, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->shippingRates()->findOrFail($rate);
        $old = $item->toArray();
        $item->delete();
        $auditLogger->log('shipping_rate.deleted', $business, $request->user(), 'shipping_rate', oldValues: $old);

        return back()->with('success', 'Delivery option removed.');
    }

    private function defaults($business): array
    {
        return [
            'name' => $business->name, 'status' => 'published', 'theme' => 'essential',
            'brand_color' => '#FE6207', 'whatsapp' => $business->whatsapp,
            'online_only' => false, 'delivery_enabled' => false, 'pickup_enabled' => true,
            'paystack_enabled' => true, 'bank_transfer_enabled' => true,
            'pay_at_pickup_enabled' => false, 'cash_on_delivery_enabled' => false,
            'reservation_minutes' => 30,
            'homepage_sections' => ['search', 'categories', 'catalogue', 'store_info'],
            'policies' => ['delivery' => 'Delivery timing and charges are confirmed at checkout.', 'returns' => 'Contact the merchant before returning an item.', 'privacy' => 'Customer details are used only to process orders.', 'terms' => 'Orders are subject to availability and payment confirmation.'],
        ];
    }

    private function ensureDefaultPages($business, array $policies): void
    {
        foreach ([
            'delivery' => ['Delivery Policy', $policies['delivery'] ?? 'Delivery timing and charges are confirmed at checkout.'],
            'returns' => ['Returns Policy', $policies['returns'] ?? 'Contact the merchant before returning an item.'],
            'privacy' => ['Privacy Policy', $policies['privacy'] ?? 'Customer details are used only to process orders.'],
            'terms' => ['Terms and Conditions', $policies['terms'] ?? 'Orders are subject to availability and payment confirmation.'],
        ] as $slug => [$title, $content]) {
            $business->storePages()->firstOrCreate(['slug' => $slug], ['title' => $title, 'content' => $content, 'status' => 'published']);
        }
    }
}
