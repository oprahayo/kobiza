<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Mail\ReceiptMail;
use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Services\OrderLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintFiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_can_publish_a_tenant_scoped_store_and_configure_shipping(): void
    {
        Storage::fake('public');
        [$owner, $business] = $this->merchant('Sprint Five Store');
        [$otherOwner] = $this->merchant('Other Store');

        $this->actingAs($owner)->post(route('store.update'), [
            'name' => 'Sprint Five Market', 'description' => 'Fast mobile shopping.', 'whatsapp' => '+2348012345678',
            'address' => '1 Orange Street', 'online_only' => false, 'delivery_enabled' => true, 'pickup_enabled' => true,
            'status' => 'published', 'theme' => 'market', 'brand_color' => '#FE6207', 'announcement' => 'Welcome',
            'product_card_style' => 'compact', 'paystack_enabled' => true, 'bank_transfer_enabled' => true,
            'pay_at_pickup_enabled' => true, 'cash_on_delivery_enabled' => true, 'reservation_minutes' => 45,
            'homepage_sections' => ['search', 'categories', 'catalogue', 'store_info'],
            'logo' => UploadedFile::fake()->image('store-logo.png', 300, 300),
            'cover' => UploadedFile::fake()->image('store-cover.jpg', 1600, 800),
        ])->assertRedirect();
        $this->actingAs($owner)->post(route('store.shipping.store'), [
            'name' => 'Lagos delivery', 'type' => 'state', 'country' => 'NG', 'state' => 'Lagos',
            'rate' => 2500, 'free_shipping_threshold' => 50000, 'estimated_delivery' => '1–2 days',
        ])->assertRedirect();

        $settings = $business->storeSetting()->firstOrFail();
        $this->assertSame('market', $settings->theme);
        $this->assertSame(45, $settings->reservation_minutes);
        $this->assertSame(['search', 'categories', 'catalogue', 'store_info'], $settings->homepage_sections);
        Storage::disk('public')->assertExists($business->fresh()->logo_path);
        Storage::disk('public')->assertExists($business->fresh()->cover_path);
        $this->assertDatabaseCount('store_pages', 4);
        $this->get(route('public.store.pages.show', [$business->public_token, 'privacy']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/StorePage')->where('page.title', 'Privacy Policy'));
        $rate = $business->shippingRates()->firstOrFail();
        $this->actingAs($otherOwner)->delete(route('store.shipping.destroy', $rate))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'store.updated']);
    }

    public function test_public_catalogue_search_product_availability_and_closed_state_are_safe(): void
    {
        [, $business] = $this->merchant('Catalogue Store');
        $product = $this->product($business, 'Orange Bag', 5, 15000);
        $this->product($business, 'Blue Cup', 0, 5000);

        $this->get(route('public.store.show', ['token' => $business->public_token, 'search' => 'Orange']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Store')->has('products.data', 1)->where('products.data.0.name', 'Orange Bag'));
        $this->get(route('public.products.show', $product->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Product')->where('product.available', 5));

        $business->storeSetting->update(['status' => 'closed']);
        $this->get(route('public.store.show', $business->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->where('store.status', 'closed'));
        $this->get(route('public.products.show', $product->public_token))->assertNotFound();
        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 1])->assertNotFound();
    }

    public function test_guest_delivery_checkout_uses_server_shipping_totals_and_creates_full_order_graph(): void
    {
        Mail::fake();
        Storage::fake('local');
        [, $business] = $this->merchant('Checkout Store');
        $business->storeSetting->update(['delivery_enabled' => true, 'pickup_enabled' => true, 'bank_transfer_enabled' => true, 'reservation_minutes' => 30]);
        $rate = $business->shippingRates()->create(['name' => 'Lagos delivery', 'type' => 'state', 'country' => 'NG', 'state' => 'Lagos', 'rate' => 2500, 'status' => 'active']);
        $product = $this->product($business, 'Checkout Product', 10, 12000);

        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 2])->assertRedirect();
        $this->get(route('public.store.checkout.show', $business->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Checkout')->has('shippingRates', 1)->where('subtotal', 24000));
        $token = (string) Str::uuid();
        $response = $this->post(route('public.store.checkout', $business->public_token), [
            'checkout_token' => $token, 'name' => 'Guest Buyer', 'email' => 'guest@example.test', 'phone' => '+2348000000001',
            'fulfilment_method' => 'delivery', 'shipping_rate_id' => $rate->id, 'address' => '5 Test Avenue',
            'city' => 'Ikeja', 'state' => 'Lagos', 'delivery_note' => 'Call on arrival', 'payment_method' => 'bank_transfer',
            'payment_proof' => UploadedFile::fake()->image('transfer.jpg'),
        ]);

        $order = $business->orders()->with(['invoice', 'fulfilment', 'payments'])->firstOrFail();
        $response->assertRedirect(route('public.orders.confirmation', $order->public_token));
        $this->assertSame(26500.0, (float) $order->grand_total);
        $this->assertSame($token, $order->client_reference);
        $this->assertSame('delivery', $order->fulfilment->method);
        $this->assertSame('under_review', $order->payments->first()->status);
        $this->assertNotNull($order->reservation_expires_at);
        $this->assertDatabaseHas('invoices', ['order_id' => $order->id, 'grand_total' => 26500]);
        $this->assertDatabaseHas('customer_addresses', ['business_id' => $business->id, 'city' => 'Ikeja', 'state' => 'Lagos']);
        $this->assertDatabaseHas('merchant_notifications', ['business_id' => $business->id, 'type' => 'payment_proof_uploaded']);
        Mail::assertSent(OrderConfirmationMail::class, 1);
        $this->assertSame(2.0, (float) $product->inventoryBalances()->firstOrFail()->fresh()->reserved_quantity);
    }

    public function test_duplicate_checkout_token_does_not_create_duplicate_orders(): void
    {
        Mail::fake();
        [, $business] = $this->merchant('Idempotent Store');
        $business->storeSetting->update(['pickup_enabled' => true, 'pay_at_pickup_enabled' => true]);
        $product = $this->product($business, 'One Order Product', 6, 3000);
        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 1]);
        $token = (string) Str::uuid();
        $payload = ['checkout_token' => $token, 'name' => 'One Buyer', 'email' => 'one@example.test', 'phone' => null, 'fulfilment_method' => 'pickup', 'pickup_location_id' => $business->locations()->first()->id, 'payment_method' => 'pay_at_pickup'];
        $this->post(route('public.store.checkout', $business->public_token), $payload)->assertRedirect();
        $order = $business->orders()->firstOrFail();
        $this->post(route('public.store.checkout', $business->public_token), $payload)->assertRedirect(route('public.orders.confirmation', $order->public_token));
        $this->assertSame(1, $business->orders()->count());
        $this->assertSame($token, $order->client_reference);
    }

    public function test_transfer_approval_generates_receipt_finalises_stock_and_updates_tracking(): void
    {
        Mail::fake();
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Approval Store');
        $business->storeSetting->update(['pickup_enabled' => true, 'bank_transfer_enabled' => true]);
        $product = $this->product($business, 'Approved Product', 8, 4000);
        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 2]);
        $this->post(route('public.store.checkout', $business->public_token), ['checkout_token' => (string) Str::uuid(), 'name' => 'Approval Buyer', 'email' => 'approve@example.test', 'fulfilment_method' => 'pickup', 'pickup_location_id' => $business->locations()->first()->id, 'payment_method' => 'bank_transfer', 'payment_proof' => UploadedFile::fake()->image('proof.png')]);
        $order = $business->orders()->with('payments')->firstOrFail();
        $payment = $order->payments->first();

        $this->actingAs($owner)->patch(route('payments.confirm', $payment))->assertRedirect();
        $order->refresh();
        $balance = $product->inventoryBalances()->firstOrFail()->fresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->stock_finalized_at);
        $this->assertSame(6.0, (float) $balance->quantity);
        $this->assertSame(0.0, (float) $balance->reserved_quantity);
        $this->assertDatabaseHas('receipts', ['business_id' => $business->id, 'payment_id' => $payment->id]);
        Mail::assertSent(ReceiptMail::class, 1);
        $this->get(route('public.orders.track.show', $order->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/OrderTracking')->where('order.status', 'confirmed')->missing('order.customer'));
    }

    public function test_expired_unpaid_reservation_releases_stock_and_records_history(): void
    {
        [, $business] = $this->merchant('Expiry Store');
        $business->storeSetting->update(['pickup_enabled' => true, 'pay_at_pickup_enabled' => true]);
        $product = $this->product($business, 'Reserved Product', 3, 1000);
        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 2]);
        $this->post(route('public.store.checkout', $business->public_token), ['checkout_token' => (string) Str::uuid(), 'name' => 'Late Buyer', 'phone' => '+2348000000002', 'fulfilment_method' => 'pickup', 'pickup_location_id' => $business->locations()->first()->id, 'payment_method' => 'pay_at_pickup']);
        $order = $business->orders()->firstOrFail();
        $order->update(['reservation_expires_at' => now()->subMinute()]);

        $this->assertSame(1, app(OrderLifecycleService::class)->expireReservations());
        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(0.0, (float) $product->inventoryBalances()->firstOrFail()->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'new_status' => 'expired']);
        $this->assertDatabaseHas('merchant_notifications', ['business_id' => $business->id, 'type' => 'reservation_expired']);
    }

    public function test_dynamic_qr_events_track_scans_cart_and_order_conversion_without_cross_tenant_access(): void
    {
        Mail::fake();
        [$owner, $business] = $this->merchant('QR Store');
        $product = $this->product($business, 'QR Product', 5, 2500);
        $this->get(route('public.products.scan', $product->public_token))->assertRedirect(route('public.products.show', $product->public_token));
        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 1]);
        $this->post(route('public.store.checkout', $business->public_token), ['name' => 'QR Buyer', 'phone' => '+2348000000003']);

        $this->assertDatabaseHas('qr_scan_events', ['business_id' => $business->id, 'qr_type' => 'product', 'order_id' => $business->orders()->value('id')]);
        $this->actingAs($owner)->get(route('codes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('analytics.total_scans', 1)->where('analytics.added_to_cart', 1)->where('analytics.orders', 1));
        [$otherOwner] = $this->merchant('QR Other');
        $order = $business->orders()->firstOrFail();
        $payment = $business->payments()->first();
        $this->actingAs($otherOwner)->get(route('orders.show', $order))->assertNotFound();
        if ($payment) {
            $this->actingAs($otherOwner)->get(route('payments.proof', $payment))->assertNotFound();
        }
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'address' => '1 Main Road', 'city' => 'Ikeja', 'state' => 'Lagos', 'country' => 'NG', 'allows_pickup' => true, 'is_shipping_origin' => true, 'is_default_pos' => true, 'pickup_hours' => 'Mon–Sat, 9am–5pm', 'status' => 'active']);
        $business->storeSetting()->create(['name' => $name, 'status' => 'published', 'theme' => 'essential', 'brand_color' => '#FE6207', 'online_only' => false, 'delivery_enabled' => false, 'pickup_enabled' => true, 'paystack_enabled' => false, 'bank_transfer_enabled' => true, 'pay_at_pickup_enabled' => false, 'cash_on_delivery_enabled' => false, 'reservation_minutes' => 30, 'homepage_sections' => ['featured', 'categories', 'new'], 'policies' => []]);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh(['storeSetting'])];
    }

    private function product(Business $business, string $name, float $stock, float $price): Product
    {
        $product = $business->products()->create(['type' => 'physical', 'name' => $name, 'slug' => Str::slug($name), 'public_token' => Str::random(40), 'selling_price' => $price, 'sku' => 'KBZ-'.Str::upper(Str::random(8)), 'barcode_type' => 'code128', 'unit' => 'piece', 'tax_rate' => 0, 'low_stock_threshold' => 1, 'track_inventory' => true, 'allow_out_of_stock' => false, 'store_visible' => true, 'has_variations' => false, 'status' => 'active']);
        InventoryBalance::create(['business_id' => $business->id, 'location_id' => $business->locations()->first()->id, 'product_id' => $product->id, 'quantity' => $stock, 'reserved_quantity' => 0, 'low_stock_threshold' => 1]);

        return $product->fresh();
    }
}
