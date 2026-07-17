<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_category_and_product_with_images_variations_and_location_stock(): void
    {
        Storage::fake('public');
        [$owner, $business] = $this->merchant('Orange Market');

        $this->actingAs($owner)->post(route('categories.store'), [
            'name' => 'Clothing',
            'parent_id' => null,
            'description' => 'Wearable products',
            'is_active' => true,
        ])->assertRedirect();

        $category = $business->categories()->firstOrFail();
        $response = $this->actingAs($owner)->post(route('products.store'), $this->productData([
            'name' => 'Kobiza Cotton Tee',
            'category_id' => $category->id,
            'sku' => null,
            'has_variations' => true,
            'initial_stock' => 0,
            'images' => [
                UploadedFile::fake()->image('front.jpg', 900, 900),
                UploadedFile::fake()->image('back.png', 900, 900),
                UploadedFile::fake()->image('detail.jpg', 900, 900),
            ],
            'variants' => [
                [
                    'name' => 'Small / Orange',
                    'selling_price' => 12000,
                    'cost_price' => 7000,
                    'sku' => 'TEE-S-ORG',
                    'barcode' => null,
                    'stock' => 8,
                    'option_values' => [
                        ['option' => 'Size', 'value' => 'Small'],
                        ['option' => 'Colour', 'value' => 'Orange'],
                    ],
                ],
                [
                    'name' => 'Large / Navy',
                    'selling_price' => 12500,
                    'cost_price' => 7200,
                    'sku' => 'TEE-L-NVY',
                    'barcode' => null,
                    'stock' => 4,
                    'option_values' => [
                        ['option' => 'Size', 'value' => 'Large'],
                        ['option' => 'Colour', 'value' => 'Navy'],
                    ],
                ],
            ],
        ]));

        $product = Product::where('business_id', $business->id)->firstOrFail();
        $response->assertRedirect(route('products.show', $product));
        $this->assertCount(3, $product->images);
        $this->assertCount(2, $product->variants);
        $this->assertSame(12.0, (float) $product->inventoryBalances->sum('quantity'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'product.created']);
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->path));
    }

    public function test_stock_addition_and_damage_create_immutable_movement_history(): void
    {
        [$owner, $business] = $this->merchant('Inventory House');
        $this->actingAs($owner)->post(route('products.store'), $this->productData([
            'name' => 'Storage Jar',
            'sku' => 'JAR-01',
            'initial_stock' => 10,
        ]));
        $product = $business->products()->firstOrFail();
        $location = $business->locations()->firstOrFail();

        $this->actingAs($owner)->post(route('inventory.adjust.store'), [
            'product_id' => $product->id,
            'product_variant_id' => null,
            'location_id' => $location->id,
            'adjustment_type' => 'add',
            'quantity' => 5,
            'reason' => 'Supplier delivery received',
        ])->assertRedirect(route('inventory.history', ['product' => $product->id]));

        $this->actingAs($owner)->post(route('inventory.adjust.store'), [
            'product_id' => $product->id,
            'product_variant_id' => null,
            'location_id' => $location->id,
            'adjustment_type' => 'damage',
            'quantity' => 1,
            'reason' => 'Cracked during shelf arrangement',
        ])->assertRedirect(route('inventory.history', ['product' => $product->id]));

        $balance = InventoryBalance::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(14.0, (float) $balance->quantity);
        $this->assertSame(['damage', 'add', 'opening_stock'], InventoryMovement::latest('id')->pluck('movement_type')->all());
        $movement = InventoryMovement::latest('id')->firstOrFail();
        $movement->reason = 'Changed history';
        $this->assertFalse($movement->save());
        $this->assertFalse($movement->delete());
        $this->assertSame('Cracked during shelf arrangement', $movement->fresh()->reason);
    }

    public function test_product_access_is_isolated_between_merchants(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('First Merchant');
        $this->actingAs($firstOwner)->post(route('products.store'), $this->productData(['name' => 'Private Product']));
        $product = $firstBusiness->products()->firstOrFail();
        [$secondOwner] = $this->merchant('Second Merchant');

        $this->actingAs($secondOwner)->get(route('products.show', $product))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('products.edit', $product))->assertNotFound();
        $this->actingAs($secondOwner)->delete(route('products.archive', $product))->assertNotFound();
    }

    public function test_cashier_without_inventory_permission_cannot_adjust_stock(): void
    {
        [$owner, $business] = $this->merchant('Permission Shop');
        $this->actingAs($owner)->post(route('products.store'), $this->productData(['name' => 'Permission Product']));
        $cashier = User::factory()->create();
        $cashierRole = Role::where('business_id', $business->id)->where('code', 'cashier')->firstOrFail();
        $business->users()->attach($cashier->id, [
            'role_id' => $cashierRole->id,
            'location_id' => $business->locations()->first()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $cashier->update(['current_business_id' => $business->id]);

        $this->actingAs($cashier)->post(route('inventory.adjust.store'), [
            'product_id' => $business->products()->first()->id,
            'location_id' => $business->locations()->first()->id,
            'adjustment_type' => 'add',
            'quantity' => 5,
            'reason' => 'Cashier should not be allowed',
        ])->assertForbidden();
    }

    public function test_sku_is_unique_inside_a_business_but_can_be_reused_by_another_business(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('SKU One');
        $this->actingAs($firstOwner)->post(route('products.store'), $this->productData(['name' => 'First', 'sku' => 'SAME-01']))->assertRedirect();
        $this->actingAs($firstOwner)->from(route('products.create'))->post(route('products.store'), $this->productData(['name' => 'Second', 'sku' => 'SAME-01']))
            ->assertSessionHasErrors('sku');

        [$secondOwner, $secondBusiness] = $this->merchant('SKU Two');
        $this->actingAs($secondOwner)->post(route('products.store'), $this->productData(['name' => 'Allowed', 'sku' => 'SAME-01']))->assertRedirect();
        $this->assertDatabaseHas('products', ['business_id' => $firstBusiness->id, 'sku' => 'SAME-01']);
        $this->assertDatabaseHas('products', ['business_id' => $secondBusiness->id, 'sku' => 'SAME-01']);
    }

    public function test_archiving_a_product_preserves_its_inventory_and_audit_history(): void
    {
        [$owner, $business] = $this->merchant('Archive Shop');
        $this->actingAs($owner)->post(route('products.store'), $this->productData(['name' => 'Seasonal Item', 'initial_stock' => 3]));
        $product = $business->products()->firstOrFail();

        $this->actingAs($owner)->delete(route('products.archive', $product))->assertRedirect(route('products.index'));

        $this->assertSoftDeleted('products', ['id' => $product->id, 'business_id' => $business->id]);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $product->id, 'quantity' => 3]);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'product.archived']);
    }

    public function test_product_can_be_searched_and_its_price_edited(): void
    {
        [$owner, $business] = $this->merchant('Search Shop');
        $this->actingAs($owner)->post(route('products.store'), $this->productData(['name' => 'Orange Travel Bag', 'sku' => 'BAG-ORANGE']));
        $this->actingAs($owner)->post(route('products.store'), $this->productData(['name' => 'Navy Notebook', 'sku' => 'BOOK-NAVY']));
        $product = $business->products()->where('sku', 'BAG-ORANGE')->firstOrFail();

        $this->actingAs($owner)->get(route('products.index', ['search' => 'Travel']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Orange Travel Bag'));

        $this->actingAs($owner)->post(route('products.update', $product), $this->productData([
            'name' => 'Orange Travel Bag',
            'sku' => 'BAG-ORANGE',
            'selling_price' => 18500,
        ]))->assertRedirect(route('products.show', $product));

        $this->assertSame(18500.0, (float) $product->fresh()->selling_price);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'product.updated']);
    }

    public function test_csv_import_creates_tenant_scoped_products_and_opening_stock(): void
    {
        [$owner, $business] = $this->merchant('Import Shop');
        $file = UploadedFile::fake()->createWithContent('products.csv', implode("\n", [
            'name,type,category,selling_price,cost_price,sku,barcode,stock,publish_to_store',
            'Imported Shirt,physical,Fashion,12000,7000,IMP-01,,6,yes',
            'Consultation,service,Services,25000,,IMP-02,,0,no',
        ]));

        $this->actingAs($owner)->post(route('products.import.store'), [
            'file' => $file,
            'location_id' => $business->locations()->first()->id,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['business_id' => $business->id, 'sku' => 'IMP-01', 'store_visible' => true]);
        $this->assertDatabaseHas('products', ['business_id' => $business->id, 'sku' => 'IMP-02', 'type' => 'service']);
        $shirt = $business->products()->where('sku', 'IMP-01')->firstOrFail();
        $this->assertSame(6.0, (float) $shirt->inventoryBalances()->sum('quantity'));
    }

    public function test_a_variation_with_stock_cannot_be_silently_removed(): void
    {
        [$owner, $business] = $this->merchant('Variation Safety Shop');
        $this->actingAs($owner)->post(route('products.store'), $this->productData([
            'name' => 'Safe Variant Product',
            'has_variations' => true,
            'variants' => [[
                'name' => 'Large',
                'selling_price' => 10000,
                'cost_price' => 5000,
                'sku' => 'SAFE-L',
                'barcode' => null,
                'stock' => 5,
                'option_values' => [['option' => 'Size', 'value' => 'Large']],
            ]],
        ]));
        $product = $business->products()->firstOrFail();

        $this->actingAs($owner)->from(route('products.edit', $product))->post(route('products.update', $product), $this->productData([
            'name' => 'Safe Variant Product',
            'has_variations' => false,
            'variants' => [],
        ]))->assertSessionHasErrors('has_variations');

        $this->assertTrue($product->fresh()->has_variations);
        $this->assertSame(5.0, (float) $product->inventoryBalances()->sum('quantity'));
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, [
            'name' => $name,
            'business_type' => 'retail',
            'category' => 'General',
            'country' => 'NG',
            'currency' => 'NGN',
            'phone' => fake()->unique()->e164PhoneNumber(),
        ]);
        $business->locations()->create([
            'name' => 'Main location',
            'type' => 'shop',
            'country' => 'NG',
            'allows_pickup' => true,
            'is_shipping_origin' => true,
            'is_default_pos' => true,
        ]);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }

    private function productData(array $overrides = []): array
    {
        $business = auth()->user()->currentBusiness;

        return array_replace_recursive([
            'type' => 'physical',
            'name' => 'Test Product',
            'category_id' => null,
            'selling_price' => 10000,
            'initial_stock' => 0,
            'location_id' => $business->locations()->first()->id,
            'store_visible' => true,
            'status' => 'active',
            'images' => [],
            'short_description' => null,
            'description' => null,
            'cost_price' => 5000,
            'compare_at_price' => null,
            'sku' => null,
            'barcode' => null,
            'unit' => 'piece',
            'weight' => null,
            'tax_rate' => null,
            'low_stock_threshold' => 5,
            'track_inventory' => true,
            'allow_out_of_stock' => false,
            'has_variations' => false,
            'variants' => [],
        ], $overrides);
    }
}
