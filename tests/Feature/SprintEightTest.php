<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseApprovalRule;
use App\Models\Role;
use App\Models\SupplierTransaction;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintEightTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_creation_is_simple_audited_and_tenant_scoped(): void
    {
        [$owner, $business] = $this->merchant('Supplier Merchant');
        $this->actingAs($owner)->post(route('procurement.suppliers.store'), [
            'name' => 'Fresh Foods Limited', 'phone' => '08030000000', 'supply_description' => 'Fresh produce',
        ])->assertRedirect();
        $supplier = $business->suppliers()->firstOrFail();
        $this->assertSame('Fresh produce', $supplier->supply_description);
        $this->assertSame('NG', $supplier->country);
        $this->assertSame(40, strlen($supplier->public_token));
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'supplier.created']);

        [$otherOwner] = $this->merchant('Other Supplier Merchant');
        $this->actingAs($otherOwner)->get(route('procurement.suppliers.show', $supplier->public_token))->assertNotFound();
        $this->actingAs($owner)->get(route('procurement.suppliers.show', $supplier->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Procurement/Suppliers/Show')->where('supplier.name', 'Fresh Foods Limited'));
    }

    public function test_purchase_order_totals_and_approval_are_calculated_on_the_server(): void
    {
        [$owner, $business, $location] = $this->merchant('Approval Merchant');
        $supplier = $this->supplier($business, $owner, 'Packaging House');
        $product = $this->product($business, $owner, 'Meal Box', 'BOX-001', 'BOXCODE', 50);
        PurchaseApprovalRule::create(['business_id' => $business->id, 'name' => 'Manager approval above 100', 'amount_threshold' => 100, 'is_active' => true, 'created_by' => $owner->id]);

        $payload = ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'expected_delivery_date' => today()->addDays(3)->toDateString(), 'idempotency_key' => 'po-approval-1', 'total' => 1, 'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 75, 'tax_rate' => 10]]];
        $this->actingAs($owner)->post(route('procurement.purchase-orders.store'), $payload)->assertRedirect();
        $order = $business->purchaseOrders()->firstOrFail();
        $this->assertSame(150.0, (float) $order->subtotal);
        $this->assertSame(15.0, (float) $order->tax_total);
        $this->assertSame(165.0, (float) $order->total);
        $this->assertSame('pending_approval', $order->status);
        $this->assertSame('pending', $order->approval_status);
        $this->assertSame('PO-000001', $order->purchase_order_number);

        $this->actingAs($owner)->post(route('procurement.purchase-orders.approve', $order->public_token))->assertRedirect();
        $this->assertSame('approved', $order->fresh()->status);
        $this->assertSame($owner->id, $order->fresh()->approved_by);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'purchase_order.approved']);
        $this->assertDatabaseHas('procurement_activities', ['business_id' => $business->id, 'activity_type' => 'purchase_order_approved']);

        $this->actingAs($owner)->post(route('procurement.purchase-orders.store'), $payload)->assertRedirect();
        $this->assertSame(1, $business->purchaseOrders()->count(), 'The purchase-order idempotency key must prevent duplicates.');
    }

    public function test_partial_and_full_receiving_updates_exact_variation_stock_costs_and_status_idempotently(): void
    {
        [$owner, $business, $location] = $this->merchant('Receiving Merchant');
        $supplier = $this->supplier($business, $owner, 'Beverage Supply');
        $product = $this->product($business, $owner, 'Soft Drink', 'DRINK-BASE', null, 100, true);
        $variant = ProductVariant::create(['business_id' => $business->id, 'product_id' => $product->id, 'name' => '50cl', 'sku' => 'DRINK-50CL', 'barcode' => '0123456789012', 'barcode_type' => 'ean13', 'cost_price' => 100, 'status' => 'active']);

        $this->actingAs($owner)->post(route('procurement.purchase-orders.store'), ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'idempotency_key' => 'po-receive-1', 'items' => [['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 120]]])->assertRedirect();
        $order = $business->purchaseOrders()->with('items')->firstOrFail();
        $line = $order->items->first();
        $first = ['purchase_order_token' => $order->public_token, 'location_id' => $location->id, 'idempotency_key' => 'receive-1', 'items' => [['purchase_order_item_id' => $line->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'received_now' => 4, 'damaged_quantity' => 1, 'rejected_quantity' => 0, 'unit_cost' => 120]]];
        $this->actingAs($owner)->post(route('procurement.receive.store'), $first)->assertRedirect();
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertSame(3.0, (float) $line->fresh()->received_quantity);
        $this->assertSame(1.0, (float) $line->fresh()->damaged_quantity);
        $balance = InventoryBalance::where('business_id', $business->id)->where('location_id', $location->id)->where('product_variant_id', $variant->id)->firstOrFail();
        $this->assertSame(3.0, (float) $balance->quantity);
        $this->assertSame(120.0, (float) $variant->fresh()->last_purchase_cost);
        $this->assertSame(120.0, (float) $variant->fresh()->weighted_average_cost);
        $this->assertDatabaseCount('product_cost_histories', 1);

        $this->actingAs($owner)->post(route('procurement.receive.store'), $first)->assertRedirect();
        $this->assertSame(3.0, (float) $balance->fresh()->quantity);
        $this->assertSame(1, $business->stockReceipts()->count());
        $this->assertSame(1, InventoryMovement::where('business_id', $business->id)->where('movement_type', 'purchase_receipt')->count());

        $this->actingAs($owner)->post(route('procurement.receive.store'), ['purchase_order_token' => $order->public_token, 'location_id' => $location->id, 'idempotency_key' => 'receive-2', 'items' => [['purchase_order_item_id' => $line->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'received_now' => 7, 'damaged_quantity' => 0, 'rejected_quantity' => 0, 'unit_cost' => 130]]])->assertRedirect();
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(10.0, (float) $balance->fresh()->quantity);
        $this->assertSame(127.0, (float) $variant->fresh()->weighted_average_cost);
        $this->assertSame(130.0, (float) $variant->fresh()->last_purchase_cost);
        $this->assertSame(2, $business->stockReceipts()->count());
    }

    public function test_excess_receiving_requires_explicit_confirmation(): void
    {
        [$owner, $business, $location] = $this->merchant('Excess Merchant');
        $supplier = $this->supplier($business, $owner, 'Bulk Supply');
        $product = $this->product($business, $owner, 'Rice Bag', 'RICE-1', 'RICEBAR', 2000);
        $this->actingAs($owner)->post(route('procurement.purchase-orders.store'), ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'idempotency_key' => 'po-excess-1', 'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 2000]]])->assertRedirect();
        $order = $business->purchaseOrders()->with('items')->firstOrFail();
        $payload = ['purchase_order_token' => $order->public_token, 'location_id' => $location->id, 'idempotency_key' => 'receive-excess-1', 'items' => [['purchase_order_item_id' => $order->items->first()->id, 'product_id' => $product->id, 'received_now' => 6, 'unit_cost' => 2000]]];
        $this->actingAs($owner)->post(route('procurement.receive.store'), $payload)->assertSessionHasErrors('excess_confirmed');
        $this->assertSame(0, $business->stockReceipts()->count());
        $this->actingAs($owner)->post(route('procurement.receive.store'), [...$payload, 'excess_confirmed' => true])->assertRedirect();
        $this->assertSame(6.0, (float) InventoryBalance::where('business_id', $business->id)->where('product_id', $product->id)->value('quantity'));
    }

    public function test_receiving_scan_resolves_exact_variation_location_and_tenant(): void
    {
        [$owner, $business, $location] = $this->merchant('Scan Receive Merchant');
        $product = $this->product($business, $owner, 'Cooking Oil', 'OIL-BASE', null, 1000, true);
        $variant = ProductVariant::create(['business_id' => $business->id, 'product_id' => $product->id, 'name' => '5 litres', 'sku' => 'OIL-5L', 'barcode' => '9876543210128', 'barcode_type' => 'ean13', 'status' => 'active']);
        InventoryBalance::create(['business_id' => $business->id, 'location_id' => $location->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 8, 'reserved_quantity' => 0, 'low_stock_threshold' => 2]);

        $response = $this->actingAs($owner)->postJson(route('api.scans.resolve'), ['barcode_value' => '9876543210128', 'barcode_format' => 'ean_13', 'scan_source' => 'web_camera', 'timestamp' => now()->toISOString(), 'location_id' => $location->id, 'mode' => 'receiving']);
        $response->assertOk()->assertJsonPath('match.variation.id', $variant->id)->assertJsonPath('match.stock.quantity', 8);

        [$otherOwner, $otherBusiness, $otherLocation] = $this->merchant('Other Scan Receive Merchant');
        $this->product($otherBusiness, $otherOwner, 'Other Oil', 'OTHER-OIL', '9876543210128', 900);
        $this->actingAs($owner)->postJson(route('api.scans.resolve'), ['barcode_value' => '9876543210128', 'barcode_format' => 'ean_13', 'scan_source' => 'keyboard', 'timestamp' => now()->toISOString(), 'location_id' => $otherLocation->id, 'mode' => 'receiving'])->assertUnprocessable();
        $this->actingAs($otherOwner)->postJson(route('api.scans.resolve'), ['barcode_value' => '9876543210128', 'barcode_format' => 'ean_13', 'scan_source' => 'keyboard', 'timestamp' => now()->toISOString(), 'location_id' => $otherLocation->id, 'mode' => 'receiving'])->assertOk()->assertJsonPath('match.product.name', 'Other Oil');
    }

    public function test_quick_restock_creates_stock_cost_supplier_transaction_and_optional_bill(): void
    {
        [$owner, $business, $location] = $this->merchant('Restock Merchant');
        $supplier = $this->supplier($business, $owner, 'Restock Supply');
        $product = $this->product($business, $owner, 'Paper Cup', 'CUP-1', 'CUPCODE', 20);
        $payload = ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'location_id' => $location->id, 'quantity' => 10, 'unit_cost' => 25, 'idempotency_key' => 'quick-restock-1'];
        $this->actingAs($owner)->post(route('procurement.quick-restock.store'), $payload)->assertRedirect();
        $this->assertSame(10.0, (float) InventoryBalance::where('business_id', $business->id)->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(250.0, (float) $supplier->fresh()->balance_cache);
        $this->assertDatabaseHas('supplier_transactions', ['business_id' => $business->id, 'supplier_id' => $supplier->id, 'transaction_type' => 'purchase', 'debit' => 250]);
        $this->assertSame(25.0, (float) $product->fresh()->last_purchase_cost);

        $this->actingAs($owner)->post(route('procurement.quick-restock.store'), [...$payload, 'idempotency_key' => 'quick-restock-2', 'quantity' => 2, 'create_bill' => true, 'due_date' => today()->addWeek()->toDateString()])->assertRedirect();
        $this->assertSame(1, $business->supplierBills()->count());
        $this->assertSame(300.0, (float) $supplier->fresh()->balance_cache);
    }

    public function test_supplier_bills_support_partial_multi_bill_and_advance_payments(): void
    {
        [$owner, $business] = $this->merchant('Bill Merchant');
        $supplier = $this->supplier($business, $owner, 'Accounts Supply');
        $this->actingAs($owner)->post(route('procurement.bills.store'), ['supplier_id' => $supplier->id, 'amount' => 1000, 'due_date' => today()->addDays(5)->toDateString(), 'idempotency_key' => 'bill-1'])->assertRedirect();
        $billOne = $business->supplierBills()->firstOrFail();
        $this->actingAs($owner)->post(route('procurement.bills.pay', $billOne->public_token), ['amount' => 400, 'method' => 'bank_transfer', 'idempotency_key' => 'pay-1'])->assertRedirect();
        $this->assertSame('partial', $billOne->fresh()->status);
        $this->assertSame(600.0, (float) $billOne->fresh()->balance_total);

        $this->actingAs($owner)->post(route('procurement.bills.store'), ['supplier_id' => $supplier->id, 'amount' => 500, 'idempotency_key' => 'bill-2'])->assertRedirect();
        $billTwo = $business->supplierBills()->whereKeyNot($billOne->id)->firstOrFail();
        $this->actingAs($owner)->post(route('procurement.payments.store'), ['supplier_id' => $supplier->id, 'amount' => 800, 'method' => 'cheque', 'idempotency_key' => 'pay-2', 'allocations' => [['supplier_bill_id' => $billOne->id, 'amount' => 600], ['supplier_bill_id' => $billTwo->id, 'amount' => 200]]])->assertRedirect();
        $this->assertSame('paid', $billOne->fresh()->status);
        $this->assertSame(300.0, (float) $billTwo->fresh()->balance_total);
        $this->assertSame(300.0, (float) $supplier->fresh()->balance_cache);

        $this->actingAs($owner)->post(route('procurement.bills.pay', $billTwo->public_token), ['amount' => 300, 'method' => 'cash', 'idempotency_key' => 'pay-3'])->assertRedirect();
        $this->actingAs($owner)->post(route('procurement.payments.store'), ['supplier_id' => $supplier->id, 'amount' => 100, 'method' => 'bank_transfer', 'idempotency_key' => 'advance-1'])->assertRedirect();
        $advance = $business->supplierPayments()->where('idempotency_key', 'advance-1')->firstOrFail();
        $this->assertSame(100.0, (float) $advance->unapplied_amount);
        $this->assertSame(-100.0, (float) $supplier->fresh()->balance_cache);
        $this->assertDatabaseHas('supplier_transactions', ['business_id' => $business->id, 'supplier_id' => $supplier->id, 'transaction_type' => 'advance_payment', 'credit' => 100]);
    }

    public function test_supplier_and_bill_attachments_are_private_audited_and_tenant_scoped(): void
    {
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Attachment Merchant');
        $supplier = $this->supplier($business, $owner, 'Document Supply');
        $this->actingAs($owner)->post(route('procurement.suppliers.documents.store', $supplier->public_token), ['name' => 'Supply agreement', 'document' => UploadedFile::fake()->create('agreement.pdf', 24, 'application/pdf')])->assertRedirect();
        $document = $supplier->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->path);
        $this->actingAs($owner)->get(route('procurement.suppliers.documents.download', $document->public_token))->assertOk();

        $this->actingAs($owner)->post(route('procurement.bills.store'), ['supplier_id' => $supplier->id, 'amount' => 250, 'idempotency_key' => 'attachment-bill', 'attachment' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')])->assertRedirect();
        $bill = $business->supplierBills()->firstOrFail();
        Storage::disk('local')->assertExists($bill->attachment_path);
        $this->actingAs($owner)->get(route('procurement.bills.attachment', $bill->public_token))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'supplier.bill_attachment_accessed']);

        [$otherOwner] = $this->merchant('Other Attachment Merchant');
        $this->actingAs($otherOwner)->get(route('procurement.suppliers.documents.download', $document->public_token))->assertNotFound();
        $this->actingAs($otherOwner)->get(route('procurement.bills.attachment', $bill->public_token))->assertNotFound();
    }

    public function test_supplier_return_deducts_stock_creates_credit_and_preserves_immutable_history(): void
    {
        [$owner, $business, $location] = $this->merchant('Return Merchant');
        $supplier = $this->supplier($business, $owner, 'Return Supply');
        $product = $this->product($business, $owner, 'Glass Bottle', 'BOTTLE-1', 'BOTTLECODE', 100);
        $this->actingAs($owner)->post(route('procurement.quick-restock.store'), ['product_id' => $product->id, 'supplier_id' => $supplier->id, 'location_id' => $location->id, 'quantity' => 5, 'unit_cost' => 100, 'idempotency_key' => 'return-stock'])->assertRedirect();
        $this->actingAs($owner)->post(route('procurement.returns.store'), ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'reason' => 'quality_issue', 'resolution' => 'supplier_credit', 'idempotency_key' => 'return-1', 'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 100]]])->assertRedirect();
        $this->assertSame(3.0, (float) InventoryBalance::where('business_id', $business->id)->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(300.0, (float) $supplier->fresh()->balance_cache);
        $this->assertSame(200.0, (float) $supplier->fresh()->credit_balance);
        $movement = InventoryMovement::where('business_id', $business->id)->where('movement_type', 'supplier_return')->firstOrFail();
        $movement->quantity_after = 99;
        $this->assertFalse($movement->save());
        $transaction = SupplierTransaction::where('business_id', $business->id)->where('transaction_type', 'supplier_credit')->firstOrFail();
        $transaction->credit = 999;
        $this->assertFalse($transaction->save());
        $this->actingAs($owner)->post(route('procurement.returns.store'), ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'reason' => 'quality_issue', 'resolution' => 'supplier_credit', 'idempotency_key' => 'return-1', 'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 100]]])->assertRedirect();
        $this->assertSame(3.0, (float) InventoryBalance::where('business_id', $business->id)->where('product_id', $product->id)->value('quantity'));
    }

    public function test_procurement_permissions_reports_and_public_tokens_do_not_leak_tenant_data(): void
    {
        [$owner, $business, $location] = $this->merchant('Report Merchant');
        $supplier = $this->supplier($business, $owner, 'Report Supply');
        $product = $this->product($business, $owner, 'Report Product', 'REPORT-1', 'REPORTCODE', 10);
        $this->actingAs($owner)->post(route('procurement.purchase-orders.store'), ['supplier_id' => $supplier->id, 'location_id' => $location->id, 'idempotency_key' => 'report-po', 'items' => [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 10]]])->assertRedirect();
        $order = $business->purchaseOrders()->firstOrFail();
        $this->actingAs($owner)->get(route('procurement.reports.index', ['type' => 'purchases-supplier']))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Procurement/Reports')->where('report.rows.0.0', 'Report Supply'));
        foreach (['purchases-product', 'purchases-category', 'purchases-location', 'supplier-balances', 'overdue-bills', 'stock-received', 'damaged-items', 'supplier-returns', 'cost-changes', 'delivery-performance'] as $type) {
            $this->actingAs($owner)->get(route('procurement.reports.index', ['type' => $type]))->assertOk();
        }
        $this->actingAs($owner)->get(route('public.purchase-orders.pdf', $order->public_token))->assertOk();

        $viewer = User::factory()->create(['current_business_id' => $business->id]);
        $role = Role::where('business_id', $business->id)->where('code', 'viewer')->firstOrFail();
        $business->users()->attach($viewer->id, ['role_id' => $role->id, 'status' => 'active', 'joined_at' => now()]);
        $this->actingAs($viewer)->get(route('procurement.index'))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('api.scans.resolve'), ['barcode_value' => 'REPORTCODE', 'barcode_format' => 'code_128', 'scan_source' => 'keyboard', 'timestamp' => now()->toISOString(), 'location_id' => $location->id, 'mode' => 'receiving'])->assertForbidden();

        [$otherOwner] = $this->merchant('Other Report Merchant');
        $this->actingAs($otherOwner)->get(route('procurement.purchase-orders.show', $order->public_token))->assertNotFound();
        $this->actingAs($otherOwner)->post(route('procurement.receive.store'), ['purchase_order_token' => $order->public_token, 'location_id' => $location->id, 'idempotency_key' => 'leak-receipt', 'items' => []])->assertNotFound();
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $location = $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'address' => '1 Kobiza Road', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'NG', 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh(), $location];
    }

    private function supplier($business, User $owner, string $name)
    {
        return $business->suppliers()->create(['public_token' => Str::random(40), 'name' => $name, 'phone' => '08020000000', 'supply_description' => 'General supplies', 'country' => 'NG', 'status' => 'active', 'created_by' => $owner->id]);
    }

    private function product($business, User $owner, string $name, string $sku, ?string $barcode, float $cost, bool $variations = false): Product
    {
        return Product::create(['business_id' => $business->id, 'type' => 'physical', 'inventory_type' => 'resale_product', 'name' => $name, 'slug' => Str::slug($name), 'public_token' => Str::random(40), 'selling_price' => $cost * 1.5, 'cost_price' => $cost, 'sku' => $sku, 'barcode' => $barcode, 'barcode_type' => 'code128', 'low_stock_threshold' => 2, 'track_inventory' => true, 'allow_out_of_stock' => false, 'store_visible' => false, 'has_variations' => $variations, 'status' => 'active', 'created_by' => $owner->id]);
    }
}
