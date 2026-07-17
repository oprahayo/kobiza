<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_update_and_add_a_note_to_a_customer(): void
    {
        [$owner, $business] = $this->merchant('Customer House');

        $this->actingAs($owner)->post(route('customers.store'), $this->customerData([
            'name' => 'Ada Nwosu',
            'phone' => '+2348012345678',
            'address' => [
                'address_line_1' => '14 Orange Avenue',
                'address_line_2' => null,
                'city' => 'Lagos',
                'state' => 'Lagos',
                'country' => 'NG',
                'postal_code' => null,
            ],
        ]))->assertRedirect();

        $customer = $business->customers()->firstOrFail();
        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'address_line_1' => '14 Orange Avenue',
            'is_default' => true,
        ]);

        $this->actingAs($owner)->patch(route('customers.update', $customer), $this->customerData([
            'name' => 'Adaobi Nwosu',
            'phone' => '+2348012345678',
        ]))->assertRedirect(route('customers.show', $customer));
        $this->actingAs($owner)->post(route('customers.notes.store', $customer), [
            'note' => 'Prefers delivery in the afternoon.',
        ])->assertRedirect();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Adaobi Nwosu']);
        $this->assertDatabaseHas('customer_notes', ['customer_id' => $customer->id, 'note' => 'Prefers delivery in the afternoon.']);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'customer.updated']);
    }

    public function test_customer_records_are_isolated_between_merchants(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('First Customer Merchant');
        $this->actingAs($firstOwner)->post(route('customers.store'), $this->customerData(['name' => 'Private Customer']));
        $customer = $firstBusiness->customers()->firstOrFail();
        [$secondOwner] = $this->merchant('Second Customer Merchant');

        $this->actingAs($secondOwner)->get(route('customers.show', $customer))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('customers.edit', $customer))->assertNotFound();
        $this->actingAs($secondOwner)->patch(route('customers.update', $customer), $this->customerData())->assertNotFound();
        $this->actingAs($secondOwner)->delete(route('customers.archive', $customer))->assertNotFound();
    }

    public function test_manual_order_uses_authoritative_totals_and_reserves_variant_stock(): void
    {
        [$owner, $business] = $this->merchant('Sales Engine Shop');
        [$product, $variant, $balance] = $this->stockedProduct($business, 10, withVariant: true);
        $customer = $this->customer($business, $owner, 'Tola Buyer');

        $response = $this->actingAs($owner)->post(route('orders.store'), $this->orderData($business, $product, [
            'customer_id' => $customer->id,
            'shipping_total' => 20,
            'items' => [[
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => 2,
                'unit_price' => 100,
                'discount' => 10,
                'tax_rate' => 7.5,
                'description' => 'Negotiated order line',
            ]],
        ]));

        $order = $business->orders()->firstOrFail();
        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame('ORD-000001', $order->order_number);
        $this->assertSame(200.0, (float) $order->subtotal);
        $this->assertSame(10.0, (float) $order->discount_total);
        $this->assertSame(14.25, (float) $order->tax_total);
        $this->assertSame(224.25, (float) $order->grand_total);
        $this->assertSame(224.25, (float) $order->balance_total);
        $this->assertSame(2.0, (float) $balance->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'new_status' => 'pending']);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'order.created']);
    }

    public function test_order_creation_prevents_overselling_and_rolls_back_partial_records(): void
    {
        [$owner, $business] = $this->merchant('Stock Guard Shop');
        [$product] = $this->stockedProduct($business, 1);

        $this->actingAs($owner)
            ->from(route('orders.create'))
            ->post(route('orders.store'), $this->orderData($business, $product, [
                'items' => [[
                    'product_id' => $product->id,
                    'product_variant_id' => null,
                    'quantity' => 2,
                    'unit_price' => 100,
                    'discount' => 0,
                    'tax_rate' => 0,
                    'description' => null,
                ]],
            ]))
            ->assertRedirect(route('orders.create'))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('carts', 0);
        $this->assertSame(0.0, (float) InventoryBalance::where('product_id', $product->id)->firstOrFail()->reserved_quantity);
    }

    public function test_cancelling_an_order_releases_reserved_stock_and_records_history(): void
    {
        [$owner, $business] = $this->merchant('Cancellation Shop');
        [$product, , $balance] = $this->stockedProduct($business, 5);
        $this->actingAs($owner)->post(route('orders.store'), $this->orderData($business, $product));
        $order = $business->orders()->firstOrFail();
        $this->assertSame(1.0, (float) $balance->fresh()->reserved_quantity);

        $this->actingAs($owner)->delete(route('orders.cancel', $order), [
            'note' => 'Customer requested cancellation.',
        ])->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->fulfilment_status);
        $this->assertSame(0.0, (float) $balance->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $order->id,
            'new_status' => 'cancelled',
            'note' => 'Customer requested cancellation.',
        ]);
    }

    public function test_order_numbers_are_sequenced_per_business_and_cross_tenant_products_are_rejected(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('Sequence One');
        [$firstProduct] = $this->stockedProduct($firstBusiness, 5);
        $this->actingAs($firstOwner)->post(route('orders.store'), $this->orderData($firstBusiness, $firstProduct));

        [$secondOwner, $secondBusiness] = $this->merchant('Sequence Two');
        [$secondProduct] = $this->stockedProduct($secondBusiness, 5);
        $this->actingAs($secondOwner)->post(route('orders.store'), $this->orderData($secondBusiness, $secondProduct));

        $this->assertSame('ORD-000001', $firstBusiness->orders()->firstOrFail()->order_number);
        $this->assertSame('ORD-000001', $secondBusiness->orders()->firstOrFail()->order_number);

        $this->actingAs($secondOwner)
            ->post(route('orders.store'), $this->orderData($secondBusiness, $firstProduct))
            ->assertSessionHasErrors('items.0.product_id');
        $this->assertSame(1, $secondBusiness->orders()->count());
    }

    public function test_cashier_can_create_orders_but_cannot_cancel_them(): void
    {
        [$owner, $business] = $this->merchant('Permission Sales Shop');
        [$product] = $this->stockedProduct($business, 5);
        $cashier = User::factory()->create();
        $cashierRole = Role::where('business_id', $business->id)->where('code', 'cashier')->firstOrFail();
        $business->users()->attach($cashier->id, [
            'role_id' => $cashierRole->id,
            'location_id' => $business->locations()->first()->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $cashier->update(['current_business_id' => $business->id]);

        $this->actingAs($cashier)->post(route('orders.store'), $this->orderData($business, $product))->assertRedirect();
        $order = $business->orders()->firstOrFail();
        $this->actingAs($cashier)->delete(route('orders.cancel', $order), ['note' => 'Not allowed.'])->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);
        $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Orders/Show')->where('order.order_number', 'ORD-000001'));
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
            'status' => 'active',
        ]);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }

    private function customerData(array $overrides = []): array
    {
        return array_replace_recursive([
            'type' => 'individual',
            'name' => 'Test Customer',
            'company_name' => null,
            'email' => null,
            'phone' => null,
            'whatsapp' => null,
            'tax_number' => null,
            'currency' => 'NGN',
            'opening_balance' => 0,
            'credit_limit' => null,
            'notes' => null,
            'status' => 'active',
            'address' => [
                'address_line_1' => null,
                'address_line_2' => null,
                'city' => null,
                'state' => null,
                'country' => 'NG',
                'postal_code' => null,
            ],
        ], $overrides);
    }

    private function customer(Business $business, User $owner, string $name): Customer
    {
        return $business->customers()->create([
            'type' => 'individual',
            'name' => $name,
            'currency' => $business->currency,
            'opening_balance' => 0,
            'status' => 'active',
            'created_by' => $owner->id,
        ]);
    }

    private function stockedProduct(Business $business, float $quantity, bool $withVariant = false): array
    {
        $product = $business->products()->create([
            'type' => 'physical',
            'name' => $withVariant ? 'Variant Product' : 'Stocked Product',
            'slug' => $withVariant ? 'variant-product' : 'stocked-product',
            'selling_price' => 100,
            'cost_price' => 40,
            'sku' => $withVariant ? 'VAR-001' : 'STK-001',
            'unit' => 'piece',
            'tax_rate' => 0,
            'track_inventory' => true,
            'allow_out_of_stock' => false,
            'store_visible' => true,
            'has_variations' => $withVariant,
            'status' => 'active',
            'created_by' => $business->owner_user_id,
        ]);
        $variant = $withVariant ? $product->variants()->create([
            'business_id' => $business->id,
            'name' => 'Orange / Large',
            'selling_price' => 100,
            'cost_price' => 40,
            'sku' => 'VAR-ORG-L',
            'status' => 'active',
            'position' => 0,
        ]) : null;
        $balance = $product->inventoryBalances()->create([
            'business_id' => $business->id,
            'location_id' => $business->locations()->firstOrFail()->id,
            'product_variant_id' => $variant?->id,
            'quantity' => $quantity,
            'reserved_quantity' => 0,
            'low_stock_threshold' => 2,
        ]);

        return [$product, $variant, $balance];
    }

    private function orderData(Business $business, Product $product, array $overrides = []): array
    {
        return array_replace_recursive([
            'customer_id' => null,
            'location_id' => $business->locations()->firstOrFail()->id,
            'shipping_total' => 0,
            'customer_note' => null,
            'internal_note' => null,
            'items' => [[
                'product_id' => $product->id,
                'product_variant_id' => null,
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
                'description' => null,
            ]],
        ], $overrides);
    }
}
