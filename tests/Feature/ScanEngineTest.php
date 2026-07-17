<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScanEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_camera_and_manual_scans_resolve_code128_ean13_and_exact_variation_at_location(): void
    {
        [$owner, $business] = $this->merchant('Scanner Shop');
        $location = $business->locations()->firstOrFail();
        $code128 = $this->product($owner, $business, ['name' => 'Camera Product', 'sku' => 'CAMERA-C128', 'initial_stock' => 7]);
        $ean = $this->product($owner, $business, ['name' => 'EAN Product', 'barcode' => '5901234123457', 'barcode_type' => 'ean13', 'initial_stock' => 4]);
        $shirt = $this->product($owner, $business, [
            'name' => 'Variation Shirt',
            'has_variations' => true,
            'variants' => [[
                'name' => 'Orange / Large',
                'selling_price' => 12500,
                'cost_price' => 7000,
                'sku' => 'SHIRT-ORANGE-L',
                'barcode' => '012345678905',
                'barcode_type' => 'upca',
                'weight' => null,
                'stock' => 3,
                'option_values' => [['option' => 'Colour', 'value' => 'Orange'], ['option' => 'Size', 'value' => 'Large']],
            ]],
        ]);
        $variant = $shirt->variants()->firstOrFail();

        $this->scan($owner, $location->id, 'CAMERA-C128', 'code_128', 'web_camera')
            ->assertOk()->assertJsonPath('match.product.id', $code128->id)->assertJsonPath('match.stock.available', 7);
        $this->scan($owner, $location->id, '5901234123457', 'ean_13', 'web_camera')
            ->assertOk()->assertJsonPath('match.product.id', $ean->id)->assertJsonPath('scan.barcode_format', 'ean_13');
        $this->scan($owner, $location->id, '012345678905', 'upc_a', 'manual')
            ->assertOk()->assertJsonPath('match.product.id', $shirt->id)->assertJsonPath('match.variation.id', $variant->id)->assertJsonPath('match.stock.available', 3);
    }

    public function test_scan_lookup_is_scoped_to_current_business_and_selected_location(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('First Scanner Tenant');
        $firstMain = $firstBusiness->locations()->firstOrFail();
        $firstSecond = $firstBusiness->locations()->create(['name' => 'Second location', 'type' => 'shop', 'country' => 'NG', 'status' => 'active']);
        $firstProduct = $this->product($firstOwner, $firstBusiness, ['name' => 'First Tenant Product', 'barcode' => '12345670', 'barcode_type' => 'ean8', 'initial_stock' => 9]);

        [$secondOwner, $secondBusiness] = $this->merchant('Second Scanner Tenant');
        $secondLocation = $secondBusiness->locations()->firstOrFail();
        $secondProduct = $this->product($secondOwner, $secondBusiness, ['name' => 'Second Tenant Product', 'barcode' => '12345670', 'barcode_type' => 'ean8', 'initial_stock' => 2]);

        $this->scan($firstOwner, $firstMain->id, '12345670', 'ean_8')
            ->assertOk()->assertJsonPath('match.product.id', $firstProduct->id)->assertJsonPath('match.stock.available', 9);
        $this->scan($firstOwner, $firstSecond->id, '12345670', 'ean_8')
            ->assertOk()->assertJsonPath('match.product.id', $firstProduct->id)->assertJsonPath('match.stock.available', 0);
        $this->scan($secondOwner, $secondLocation->id, '12345670', 'ean_8')
            ->assertOk()->assertJsonPath('match.product.id', $secondProduct->id)->assertJsonMissing(['id' => $firstProduct->id]);
        $this->actingAs($firstOwner)->postJson(route('api.scans.resolve'), $this->scanPayload($secondLocation->id, '12345670'))->assertUnprocessable();
    }

    public function test_unknown_and_archived_barcodes_are_not_resolved_or_sold(): void
    {
        [$owner, $business] = $this->merchant('Archived Scanner Shop');
        $location = $business->locations()->firstOrFail();
        $product = $this->product($owner, $business, ['name' => 'Archived Product', 'sku' => 'ARCHIVE-SCAN', 'initial_stock' => 2]);

        $this->scan($owner, $location->id, 'UNKNOWN-CODE', 'code_128')
            ->assertNotFound()->assertJson(['found' => false, 'message' => 'Product Not Found']);
        $this->actingAs($owner)->delete(route('products.archive', $product))->assertRedirect();
        $this->scan($owner, $location->id, 'ARCHIVE-SCAN', 'code_128')->assertNotFound();

        $this->actingAs($owner)->postJson(route('api.pos.orders.sync'), $this->salePayload($location->id, $product->id))
            ->assertUnprocessable();
    }

    public function test_pos_sync_revalidates_scan_and_idempotently_creates_exact_variation_order(): void
    {
        [$owner, $business] = $this->merchant('POS Scan Shop');
        $location = $business->locations()->firstOrFail();
        $product = $this->product($owner, $business, [
            'name' => 'POS Variant Product',
            'has_variations' => true,
            'variants' => [[
                'name' => 'Blue', 'selling_price' => 2000, 'cost_price' => 1000, 'sku' => 'POS-BLUE',
                'barcode' => '4006381333931', 'barcode_type' => 'ean13', 'weight' => null, 'stock' => 5,
                'option_values' => [['option' => 'Colour', 'value' => 'Blue']],
            ]],
        ]);
        $variant = $product->variants()->firstOrFail();
        $payload = $this->salePayload($location->id, $product->id, $variant->id);

        $first = $this->actingAs($owner)->postJson(route('api.pos.orders.sync'), $payload)
            ->assertCreated()->assertJsonPath('synced', true)->assertJsonPath('duplicate', false);
        $this->actingAs($owner)->postJson(route('api.pos.orders.sync'), $payload)
            ->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('order.id', $first->json('order.id'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['business_id' => $business->id, 'channel' => 'pos', 'client_reference' => $payload['client_reference']]);
        $this->assertDatabaseHas('order_items', ['order_id' => $first->json('order.id'), 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 2]);
        $this->assertSame(2.0, (float) $variant->inventoryBalances()->where('location_id', $location->id)->firstOrFail()->fresh()->reserved_quantity);
    }

    public function test_scan_permissions_cache_and_workspace_routes_are_enforced(): void
    {
        [$owner, $business] = $this->merchant('Permission Scanner Shop');
        $location = $business->locations()->firstOrFail();
        $product = $this->product($owner, $business, ['sku' => 'CACHE-ITEM', 'initial_stock' => 3, 'cost_price' => 999]);
        $viewer = User::factory()->create(['current_business_id' => $business->id]);
        $viewerRole = $business->roles()->where('code', 'viewer')->firstOrFail();
        $business->users()->attach($viewer->id, ['role_id' => $viewerRole->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($viewer)->postJson(route('api.scans.resolve'), $this->scanPayload($location->id, 'CACHE-ITEM'))->assertForbidden();
        $this->actingAs($viewer)->get(route('pos.index'))->assertForbidden();
        $this->actingAs($owner)->getJson(route('api.scans.cache', ['location_id' => $location->id, 'mode' => 'pos']))
            ->assertOk()->assertJsonPath('business_id', $business->id)->assertJsonPath('location_id', $location->id)
            ->assertJsonPath('products.0.product.id', $product->id)->assertJsonMissingPath('products.0.product.cost_price');
        $this->actingAs($owner)->get(route('scan.products'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Scanner/Index')->where('mode', 'lookup'));
        $this->actingAs($owner)->get(route('scan.inventory'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Scanner/Index')->where('mode', 'inventory'));
    }

    public function test_unknown_scan_prefills_new_product_form_with_barcode_and_format(): void
    {
        [$owner] = $this->merchant('Prefill Scanner Shop');

        $this->actingAs($owner)->get(route('products.create', ['barcode' => '5901234123457', 'format' => 'ean13']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Products/Form')
            ->where('scannedCode.value', '5901234123457')
            ->where('scannedCode.format', 'ean13'));
    }

    private function scan(User $user, int $locationId, string $value, string $format = 'code_128', string $source = 'web_camera')
    {
        return $this->actingAs($user)->postJson(route('api.scans.resolve'), $this->scanPayload($locationId, $value, $format, $source));
    }

    private function scanPayload(int $locationId, string $value, string $format = 'code_128', string $source = 'web_camera'): array
    {
        return ['barcode_value' => $value, 'barcode_format' => $format, 'scan_source' => $source, 'timestamp' => now()->toISOString(), 'location_id' => $locationId, 'mode' => 'pos'];
    }

    private function salePayload(int $locationId, int $productId, ?int $variantId = null): array
    {
        return [
            'client_reference' => 'offline-'.fake()->uuid(),
            'customer_id' => null,
            'location_id' => $locationId,
            'shipping_total' => 0,
            'customer_note' => null,
            'internal_note' => 'Synced from Kobiza POS.',
            'items' => [[
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'quantity' => 2,
                'unit_price' => 2000,
                'discount' => 0,
                'tax_rate' => 0,
                'description' => null,
            ]],
        ];
    }

    private function product(User $owner, Business $business, array $overrides = []): Product
    {
        $this->actingAs($owner)->post(route('products.store'), array_replace_recursive([
            'type' => 'physical', 'name' => 'Scanner Product', 'category_id' => null, 'selling_price' => 2000,
            'initial_stock' => 0, 'location_id' => $business->locations()->firstOrFail()->id, 'store_visible' => false,
            'status' => 'active', 'images' => [], 'short_description' => null, 'description' => null, 'cost_price' => 1000,
            'compare_at_price' => null, 'sku' => null, 'barcode' => null, 'barcode_type' => 'code128', 'unit' => 'piece',
            'weight' => null, 'tax_rate' => 0, 'low_stock_threshold' => 2, 'track_inventory' => true,
            'allow_out_of_stock' => false, 'has_variations' => false, 'variants' => [],
        ], $overrides))->assertRedirect();

        return $business->products()->latest('id')->firstOrFail();
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, [
            'name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG',
            'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber(),
        ]);
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'country' => 'NG', 'allows_pickup' => true, 'is_shipping_origin' => true, 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }
}
