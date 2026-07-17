<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Mail\ReceiptMail;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintFourTest extends TestCase
{
    use RefreshDatabase;

    public function test_simple_product_creation_generates_tenant_codes_and_stable_public_page(): void
    {
        [$owner, $business] = $this->merchant('Code Shop');

        $this->actingAs($owner)->post(route('products.store'), $this->productData($business, [
            'name' => 'Orange Travel Cup',
            'sku' => null,
            'barcode' => null,
            'initial_stock' => 8,
            'store_visible' => true,
        ]))->assertRedirect();

        $product = $business->products()->firstOrFail();
        $this->assertMatchesRegularExpression('/^KBZ-[A-Z0-9]{8}$/', $product->sku);
        $this->assertSame(40, strlen($product->public_token));
        $this->assertSame('code128', $product->barcode_type);
        $this->actingAs($owner)->get(route('products.codes.barcode', $product))->assertOk()->assertHeader('content-type', 'image/svg+xml');
        $this->actingAs($owner)->get(route('products.codes.qr', $product))->assertOk()->assertHeader('content-type', 'image/svg+xml');
        $this->actingAs($owner)->get(route('products.codes.labels', [$product, 'format' => 'a4']))->assertOk()->assertSee('Orange Travel Cup');

        $this->get(route('public.products.show', $product->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Product')->where('product.name', 'Orange Travel Cup'));
        $oldToken = $product->public_token;
        $product->update(['slug' => 'renamed-product']);
        $this->get(route('public.products.scan', $oldToken))->assertRedirect(route('public.products.show', $oldToken));
        $this->assertSame(1, $product->fresh()->qr_scan_count);
        $this->get(route('public.products.show', $oldToken))->assertOk();
    }

    public function test_manual_ean_validation_and_barcode_uniqueness_are_scoped_per_tenant(): void
    {
        [$owner, $business] = $this->merchant('EAN Shop');
        $this->actingAs($owner)->from(route('products.create'))->post(route('products.store'), $this->productData($business, [
            'name' => 'Invalid EAN',
            'barcode' => '12345',
            'barcode_type' => 'ean13',
        ]))->assertSessionHasErrors('barcode');

        $this->actingAs($owner)->post(route('products.store'), $this->productData($business, [
            'name' => 'Valid EAN',
            'barcode' => '1234567890128',
            'barcode_type' => 'ean13',
        ]))->assertRedirect();
        $this->actingAs($owner)->from(route('products.create'))->post(route('products.store'), $this->productData($business, [
            'name' => 'Duplicate EAN',
            'barcode' => '1234567890128',
            'barcode_type' => 'ean13',
        ]))->assertSessionHasErrors('barcode');

        [$secondOwner, $secondBusiness] = $this->merchant('Other EAN Shop');
        $this->actingAs($secondOwner)->post(route('products.store'), $this->productData($secondBusiness, [
            'name' => 'Reusable EAN',
            'barcode' => '1234567890128',
            'barcode_type' => 'ean13',
        ]))->assertRedirect();
    }

    public function test_product_checkout_is_blocked_when_unpublished_unavailable_or_business_suspended(): void
    {
        [$owner, $business] = $this->merchant('Availability Shop');
        $product = $this->createProduct($owner, $business, ['name' => 'Limited Item', 'initial_stock' => 1, 'store_visible' => true]);

        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 2])->assertSessionHasErrors('quantity');
        $product->update(['store_visible' => false]);
        $this->get(route('public.products.show', $product->public_token))->assertNotFound();
        $product->update(['store_visible' => true]);
        $business->update(['status' => 'suspended']);
        $this->get(route('public.products.show', $product->public_token))->assertNotFound();
        $this->get(route('public.store.show', $business->public_token))->assertNotFound();
    }

    public function test_customer_can_add_product_to_cart_and_checkout_to_order_and_invoice(): void
    {
        [$owner, $business] = $this->merchant('Public Checkout Shop');
        $product = $this->createProduct($owner, $business, ['name' => 'Customer QR Product', 'initial_stock' => 5, 'selling_price' => 12500, 'store_visible' => true]);

        $this->post(route('public.products.cart', $product->public_token), ['quantity' => 2])
            ->assertRedirect(route('public.store.cart', $business->public_token));
        $response = $this->post(route('public.store.checkout', $business->public_token), [
            'name' => 'Public Buyer',
            'email' => 'buyer@example.test',
            'phone' => '+2348011112222',
        ]);

        $invoice = $business->invoices()->firstOrFail();
        $response->assertRedirect(route('public.invoices.show', $invoice->public_token));
        $this->assertDatabaseHas('orders', ['business_id' => $business->id, 'channel' => 'store', 'grand_total' => 25000]);
        $this->assertDatabaseHas('invoices', ['business_id' => $business->id, 'order_id' => $business->orders()->value('id'), 'grand_total' => 25000]);
        $this->assertSame(2.0, (float) $product->inventoryBalances()->firstOrFail()->fresh()->reserved_quantity);
        $this->assertStringNotContainsString('/'.$invoice->id, route('public.invoices.show', $invoice->public_token));
    }

    public function test_invoice_creation_uses_server_totals_public_token_activity_and_pdf(): void
    {
        [$owner, $business] = $this->merchant('Invoice Shop');
        $customer = $this->customer($business, $owner, 'Ada Buyer', 'ada@example.test');
        $product = $this->createProduct($owner, $business, ['name' => 'Invoice Product', 'selling_price' => 1000]);

        $this->actingAs($owner)->post(route('invoices.store'), $this->invoiceData($business, $customer, $product, [
            'shipping_total' => 50,
            'items' => [[
                'product_id' => $product->id,
                'product_variant_id' => null,
                'quantity' => 2,
                'unit_price' => 1000,
                'discount' => 100,
                'tax_rate' => 7.5,
                'description' => null,
            ]],
        ]))->assertRedirect();

        $invoice = $business->invoices()->firstOrFail();
        $this->assertSame('INV-000001', $invoice->invoice_number);
        $this->assertSame(2092.5, (float) $invoice->grand_total);
        $this->assertSame(40, strlen($invoice->public_token));
        $this->assertDatabaseHas('invoice_activities', ['invoice_id' => $invoice->id, 'type' => 'created']);
        $this->actingAs($owner)->get(route('invoices.pdf', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('public.invoices.show', $invoice->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Invoice')
            ->where('invoice.customer_name', 'Ada Buyer')
            ->missing('invoice.customer_phone')
            ->missing('invoice.customer_email'));
        $this->assertNotNull($invoice->fresh()->viewed_at);
    }

    public function test_partial_and_split_payments_allocate_safely_and_generate_receipts(): void
    {
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Split Payment Shop');
        $customer = $this->customer($business, $owner, 'Split Buyer', 'split@example.test');
        $product = $this->createProduct($owner, $business, ['selling_price' => 1000]);
        $invoice = $this->createInvoice($owner, $business, $customer, $product);

        $this->actingAs($owner)->post(route('invoices.payments.store', $invoice), [
            'payments' => [
                ['amount' => 400, 'method' => 'cash', 'status' => 'confirmed', 'reference' => null, 'notes' => null],
                ['amount' => 600, 'method' => 'bank_transfer', 'status' => 'pending', 'reference' => 'TRANSFER-1', 'notes' => null, 'proof' => UploadedFile::fake()->image('proof.jpg')],
            ],
        ])->assertRedirect();

        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame(400.0, (float) $invoice->fresh()->paid_total);
        $this->assertSame(600.0, (float) $invoice->fresh()->balance_total);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('receipts', 1);
        $pending = $business->payments()->where('status', 'pending')->firstOrFail();
        Storage::disk('local')->assertExists($pending->proof_path);

        $this->actingAs($owner)->patch(route('payments.confirm', $pending))->assertRedirect();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(0.0, (float) $invoice->fresh()->balance_total);
        $this->assertDatabaseCount('receipts', 2);
        $this->assertSame(['RCT-000001', 'RCT-000002'], Receipt::orderBy('id')->pluck('receipt_number')->all());
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'receipt.generated']);
    }

    public function test_invoice_and_receipt_email_public_verification_and_qr_centre_work(): void
    {
        Mail::fake();
        [$owner, $business] = $this->merchant('Document Shop');
        $customer = $this->customer($business, $owner, 'Email Buyer', 'mail@example.test');
        $product = $this->createProduct($owner, $business);
        $invoice = $this->createInvoice($owner, $business, $customer, $product);
        $this->actingAs($owner)->post(route('invoices.email', $invoice))->assertRedirect();
        Mail::assertSent(InvoiceMail::class, 1);

        app(PaymentService::class)->record($business, $invoice, $owner, ['amount' => $invoice->balance_total, 'method' => 'cash', 'status' => 'confirmed']);
        $receipt = $business->receipts()->firstOrFail();
        $this->actingAs($owner)->post(route('receipts.email', $receipt))->assertRedirect();
        Mail::assertSent(ReceiptMail::class, 1);
        $this->get(route('public.receipts.show', $receipt->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Receipt')->where('receipt.receipt_number', 'RCT-000001')->missing('receipt.proof_path'));
        $this->get(route('public.receipts.show', str_repeat('x', 40)))->assertNotFound();
        $this->actingAs($owner)->get(route('codes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Codes/Index')->has('products', 1)->has('invoices', 1)->has('receipts', 1));
    }

    public function test_signed_paystack_webhook_is_verified_and_idempotent(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        [$owner, $business] = $this->merchant('Webhook Shop');
        $customer = $this->customer($business, $owner, 'Gateway Buyer', 'gateway@example.test');
        $product = $this->createProduct($owner, $business, ['selling_price' => 1500]);
        $invoice = $this->createInvoice($owner, $business, $customer, $product);
        $payment = app(PaymentService::class)->startGateway($business, $invoice, 'KBZ-GATEWAY-001');
        $payload = ['event' => 'charge.success', 'data' => ['id' => 881122, 'reference' => 'KBZ-GATEWAY-001', 'amount' => 150000, 'currency' => 'NGN']];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->call('POST', route('webhooks.paystack'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'bad'], $raw)->assertUnauthorized();
        $signature = hash_hmac('sha512', $raw, 'paystack-test-secret');
        $this->call('POST', route('webhooks.paystack'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $raw)->assertOk();
        $this->call('POST', route('webhooks.paystack'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $raw)->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame('confirmed', $payment->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertDatabaseCount('receipts', 1);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_financial_and_code_routes_are_isolated_between_tenants(): void
    {
        [$firstOwner, $firstBusiness] = $this->merchant('Private Finance One');
        $customer = $this->customer($firstBusiness, $firstOwner, 'Private Buyer', 'private@example.test');
        $product = $this->createProduct($firstOwner, $firstBusiness);
        $invoice = $this->createInvoice($firstOwner, $firstBusiness, $customer, $product);
        app(PaymentService::class)->record($firstBusiness, $invoice, $firstOwner, ['amount' => $invoice->balance_total, 'method' => 'cash', 'status' => 'confirmed']);
        $payment = $firstBusiness->payments()->firstOrFail();
        $receipt = $firstBusiness->receipts()->firstOrFail();
        [$secondOwner] = $this->merchant('Private Finance Two');

        $this->actingAs($secondOwner)->get(route('products.codes.qr', $product))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('invoices.show', $invoice))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('codes.invoices.qr', $invoice))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('receipts.show', $receipt))->assertNotFound();
        $this->actingAs($secondOwner)->get(route('codes.receipts.qr', $receipt))->assertNotFound();
        $this->actingAs($secondOwner)->patch(route('payments.confirm', $payment))->assertNotFound();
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
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'country' => 'NG', 'allows_pickup' => true, 'is_shipping_origin' => true, 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }

    private function productData(Business $business, array $overrides = []): array
    {
        return array_replace_recursive([
            'type' => 'physical',
            'name' => 'Sprint Four Product',
            'category_id' => null,
            'selling_price' => 1000,
            'initial_stock' => 0,
            'location_id' => $business->locations()->firstOrFail()->id,
            'store_visible' => false,
            'status' => 'active',
            'images' => [],
            'short_description' => null,
            'description' => null,
            'cost_price' => 400,
            'compare_at_price' => null,
            'sku' => null,
            'barcode' => null,
            'barcode_type' => 'code128',
            'unit' => 'piece',
            'weight' => null,
            'tax_rate' => 0,
            'low_stock_threshold' => 2,
            'track_inventory' => true,
            'allow_out_of_stock' => false,
            'has_variations' => false,
            'variants' => [],
        ], $overrides);
    }

    private function createProduct(User $owner, Business $business, array $overrides = []): Product
    {
        $this->actingAs($owner)->post(route('products.store'), $this->productData($business, $overrides))->assertRedirect();

        return $business->products()->latest('id')->firstOrFail();
    }

    private function customer(Business $business, User $owner, string $name, string $email): Customer
    {
        return $business->customers()->create(['type' => 'individual', 'name' => $name, 'email' => $email, 'currency' => $business->currency, 'opening_balance' => 0, 'status' => 'active', 'created_by' => $owner->id]);
    }

    private function invoiceData(Business $business, Customer $customer, Product $product, array $overrides = []): array
    {
        return array_replace_recursive([
            'customer_id' => $customer->id,
            'location_id' => $business->locations()->firstOrFail()->id,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(7)->toDateString(),
            'shipping_total' => 0,
            'notes' => null,
            'terms' => null,
            'payment_instructions' => null,
            'save_as_draft' => false,
            'items' => [[
                'product_id' => $product->id,
                'product_variant_id' => null,
                'quantity' => 1,
                'unit_price' => $product->selling_price,
                'discount' => 0,
                'tax_rate' => 0,
                'description' => null,
            ]],
        ], $overrides);
    }

    private function createInvoice(User $owner, Business $business, Customer $customer, Product $product): Invoice
    {
        $this->actingAs($owner)->post(route('invoices.store'), $this->invoiceData($business, $customer, $product))->assertRedirect();

        return $business->invoices()->latest('id')->firstOrFail();
    }
}
