<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessPresetService;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintFiveHospitalityTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_preset_creates_relevant_categories_stations_and_defaults(): void
    {
        [$owner, $business] = $this->restaurant('Preset Restaurant');

        $this->assertTrue($business->hospitalityProfile->enabled);
        $this->assertSame('restaurant', $business->hospitalityProfile->template);
        $this->assertEqualsCanonicalizing(['Starters', 'Main meals', 'Drinks', 'Desserts'], $business->categories()->whereNull('parent_id')->pluck('name')->all());
        $this->assertGreaterThan(4, $business->categories()->count());
        $this->assertEqualsCanonicalizing(['Kitchen', 'Bar', 'Grill', 'Dessert', 'Shisha', 'General'], $business->preparationStations()->pluck('name')->all());
        $this->assertSame('bar', $business->categories()->where('name', 'Drinks')->firstOrFail()->preparationStation->type);
        $this->assertSame('T01', $business->servicePoints()->firstOrFail()->code);
        $this->assertSame(40, strlen($business->servicePoints()->firstOrFail()->qrCode->public_token));

        $this->actingAs($owner)->get(route('products.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Products/Form')
            ->where('preset.label', 'Restaurant')
            ->where('preset.hospitality', true)
            ->has('stations', 6));
    }

    public function test_bulk_service_points_qr_codes_assignments_and_tenant_isolation(): void
    {
        [$owner, $business] = $this->restaurant('Twenty Tables');
        $area = $business->venueAreas()->firstOrFail();

        $this->actingAs($owner)->post(route('hospitality.points.bulk'), [
            'venue_area_id' => $area->id,
            'type' => 'table',
            'prefix' => 'T',
            'start' => 1,
            'quantity' => 20,
            'capacity' => 4,
            'seats' => 4,
        ])->assertRedirect();

        $this->assertSame(20, $business->servicePoints()->count());
        $this->assertSame(20, $business->servicePoints()->whereHas('qrCode')->count());
        $this->assertSame(80, $business->servicePoints()->withCount('seats')->get()->sum('seats_count'));
        $points = $business->servicePoints()->whereIn('code', ['T01', 'T02', 'T03', 'T04', 'T05'])->pluck('id')->all();
        $this->actingAs($owner)->post(route('hospitality.points.assign'), ['service_point_ids' => $points, 'user_id' => $owner->id])->assertRedirect();
        $this->assertDatabaseCount('service_point_assignments', 5);
        $this->actingAs($owner)->get(route('hospitality.points.print'))->assertOk()->assertSee('T20');

        [$otherOwner] = $this->restaurant('Other Venue');
        $this->actingAs($otherOwner)->from(route('hospitality.index'))->post(route('hospitality.points.assign'), ['service_point_ids' => [$points[0]], 'user_id' => $otherOwner->id])
            ->assertRedirect(route('hospitality.index'))->assertSessionHasErrors('service_point_ids.0');
        $this->actingAs($otherOwner)->get(route('hospitality.points.qr', $points[0]))->assertNotFound();
        $this->assertDatabaseCount('service_point_assignments', 5);
    }

    public function test_waiter_can_view_live_hospitality_queues_without_configuration_permission(): void
    {
        [, $business] = $this->restaurant('Permission Restaurant');
        $waiter = User::factory()->create(['current_business_id' => $business->id]);
        $cashierRole = $business->roles()->where('code', 'cashier')->firstOrFail();
        $business->users()->attach($waiter->id, ['role_id' => $cashierRole->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($waiter)->get(route('hospitality.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Hospitality/Index'));
        $this->actingAs($waiter)->post(route('hospitality.areas.store'), ['location_id' => $business->locations()->first()->id, 'name' => 'Private Area'])->assertForbidden();
        $this->actingAs($waiter)->get(route('hospitality.points.print'))->assertForbidden();
    }

    public function test_qr_table_order_routes_to_stations_reuses_session_accepts_payment_and_closes(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
        [$owner, $business] = $this->restaurant('Service Journey');
        $area = $business->venueAreas()->firstOrFail();
        $this->actingAs($owner)->post(route('hospitality.points.bulk'), ['venue_area_id' => $area->id, 'type' => 'table', 'prefix' => 'T', 'start' => 1, 'quantity' => 3, 'capacity' => 4, 'seats' => 0]);
        $point = $business->servicePoints()->where('code', 'T03')->firstOrFail();
        $this->actingAs($owner)->post(route('hospitality.points.assign'), ['service_point_ids' => [$point->id], 'user_id' => $owner->id]);
        $food = $this->product($business, 'Jollof Rice', 'Main meals', 5000);
        $drink = $this->product($business, 'Orange Juice', 'Drinks', 1500);
        $soldOut = $this->product($business, 'Sold Out Special', 'Main meals', 8000);
        $soldOut->inventoryBalances()->update(['quantity' => 0]);

        $this->get(route('public.hospitality.scan', $point->qrCode->public_token))
            ->assertRedirect(route('public.store.show', $business->public_token));
        $this->get(route('public.store.show', $business->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('store.service_point.code', 'T03')
            ->where('store.hospitality.enabled', true)
            ->has('products.data', 2)
            ->has('categories', 2));
        $this->post(route('public.products.cart', $food->public_token), ['quantity' => 1, 'notes' => 'No pepper']);
        $this->post(route('public.products.cart', $drink->public_token), ['quantity' => 2, 'notes' => 'Very cold']);
        $this->post(route('public.store.checkout', $business->public_token), [
            'checkout_token' => (string) Str::uuid(),
            'name' => 'Table Guest',
            'phone' => '+2348000000099',
            'fulfilment_method' => 'dine_in',
            'payment_method' => 'pay_later',
        ])->assertRedirect();

        $firstOrder = $business->orders()->with(['tableSession', 'stationRoutes.station', 'items'])->firstOrFail();
        $this->assertSame('T03', $firstOrder->servicePoint->code);
        $this->assertSame('new', $firstOrder->hospitality_status);
        $this->assertSame($owner->id, $firstOrder->tableSession->assigned_user_id);
        $this->assertSame('No pepper', $firstOrder->items->firstWhere('product_id', $food->id)->description);
        $this->assertEqualsCanonicalizing(['Kitchen', 'Bar'], $firstOrder->stationRoutes->pluck('station.name')->all());
        $this->assertDatabaseHas('staff_order_alerts', ['business_id' => $business->id, 'user_id' => $owner->id, 'order_id' => $firstOrder->id, 'type' => 'new_order']);
        $this->assertDatabaseMissing('payments', ['order_id' => $firstOrder->id]);

        $this->post(route('public.products.cart', $drink->public_token), ['quantity' => 1, 'notes' => 'Second round']);
        $this->post(route('public.store.checkout', $business->public_token), [
            'checkout_token' => (string) Str::uuid(),
            'name' => 'Table Guest',
            'phone' => '+2348000000099',
            'payment_method' => 'pay_later',
        ])->assertRedirect();
        $this->assertSame(2, $business->orders()->count());
        $this->assertSame(1, $business->tableSessions()->count());
        $session = $business->tableSessions()->firstOrFail();
        $this->assertSame(9500.0, (float) $session->fresh()->balance_total);

        foreach (['accepted', 'preparing', 'ready', 'served', 'awaiting_payment'] as $status) {
            $this->actingAs($owner)->patch(route('hospitality.orders.status', $firstOrder), ['status' => $status])->assertRedirect();
        }
        $this->get(route('public.orders.track.show', $firstOrder->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'awaiting_payment')
            ->where('order.service_point.code', 'T03'));
        $this->post(route('public.hospitality.request', $firstOrder->public_token), ['type' => 'waiter', 'note' => 'More water'])->assertRedirect();
        $this->assertDatabaseHas('waiter_requests', ['business_id' => $business->id, 'service_point_id' => $point->id, 'request_type' => 'waiter']);

        $this->actingAs($owner)->post(route('hospitality.sessions.payments.store', $session), ['amount' => 9500, 'method' => 'cash'])->assertRedirect();
        $this->assertSame(0.0, (float) $session->fresh()->balance_total);
        $this->assertSame(2, $business->receipts()->count());
        $this->assertSame(2, $business->orders()->where('payment_status', 'paid')->count());
        $this->assertSame(99.0, (float) $food->inventoryBalances()->firstOrFail()->fresh()->quantity);
        $this->assertSame(97.0, (float) $drink->inventoryBalances()->firstOrFail()->fresh()->quantity);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('metrics.sales', 9500)
            ->where('metrics.received', 9500));
        $this->actingAs($owner)->patch(route('hospitality.sessions.close', $session))->assertRedirect();
        $this->assertSame('closed', $session->fresh()->status);
        $this->assertSame('available', $point->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'hospitality.session_closed']);

        [$otherOwner] = $this->otherMerchant('Unrelated Merchant');
        $this->actingAs($otherOwner)->get(route('orders.show', $firstOrder))->assertNotFound();
        $this->actingAs($otherOwner)->patch(route('hospitality.orders.status', $firstOrder), ['status' => 'accepted'])->assertNotFound();
        $this->actingAs($otherOwner)->post(route('hospitality.sessions.payments.store', $session), ['amount' => 1, 'method' => 'cash'])->assertNotFound();
    }

    private function restaurant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, [
            'name' => $name,
            'business_type' => 'restaurant',
            'category' => 'Food and Drinks',
            'country' => 'NG',
            'currency' => 'NGN',
            'phone' => fake()->unique()->e164PhoneNumber(),
        ]);
        $presets = app(BusinessPresetService::class);
        $presets->apply($business, 'restaurant');
        $location = $business->locations()->create(['name' => 'Main Restaurant', 'type' => 'shop', 'address' => '1 Orange Street', 'city' => 'Ikeja', 'state' => 'Lagos', 'country' => 'NG', 'allows_pickup' => false, 'is_shipping_origin' => true, 'is_default_pos' => true, 'status' => 'active']);
        $presets->applyLocationDefaults($business->fresh(), $location);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh(['hospitalityProfile', 'storeSetting'])];
    }

    private function product(Business $business, string $name, string $categoryName, float $price): Product
    {
        $category = $business->categories()->where('name', $categoryName)->firstOrFail();
        $product = $business->products()->create([
            'category_id' => $category->id,
            'type' => 'physical',
            'name' => $name,
            'slug' => Str::slug($name),
            'public_token' => Str::random(40),
            'selling_price' => $price,
            'sku' => 'KBZ-'.Str::upper(Str::random(8)),
            'barcode_type' => 'code128',
            'unit' => 'plate',
            'tax_rate' => 0,
            'low_stock_threshold' => 2,
            'track_inventory' => true,
            'allow_out_of_stock' => false,
            'store_visible' => true,
            'has_variations' => false,
            'status' => 'active',
        ]);
        InventoryBalance::create(['business_id' => $business->id, 'location_id' => $business->locations()->first()->id, 'product_id' => $product->id, 'quantity' => 100, 'reserved_quantity' => 0, 'low_stock_threshold' => 2]);

        return $product->fresh();
    }

    private function otherMerchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'country' => 'NG', 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }
}
