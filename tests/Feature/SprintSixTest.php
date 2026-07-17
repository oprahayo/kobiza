<?php

namespace Tests\Feature;

use App\Mail\CustomerStatementMail;
use App\Mail\InvoiceMail;
use App\Models\Business;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Services\InvoiceReminderService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintSixTest extends TestCase
{
    use RefreshDatabase;

    public function test_expenses_are_simple_audited_and_tenant_scoped(): void
    {
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Expense Merchant');
        $category = $business->expenseCategories()->where('name', 'Transport')->firstOrFail();
        $location = $business->locations()->firstOrFail();

        $this->actingAs($owner)->post(route('finance.expenses.store'), [
            'description' => 'Courier delivery', 'amount' => 4500, 'expense_category_id' => $category->id,
            'payment_method' => 'bank_transfer', 'location_id' => $location->id,
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertRedirect();

        $expense = $business->expenses()->firstOrFail();
        $this->assertSame('NGN', $expense->currency);
        $this->assertSame($owner->id, $expense->created_by);
        $this->assertSame(today()->toDateString(), $expense->expense_date->toDateString());
        Storage::disk('local')->assertExists($expense->receipt_path);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'expense.created']);
        $this->actingAs($owner)->get(route('finance.expenses.receipt', $expense))->assertOk();

        [$otherOwner] = $this->merchant('Other Expense Merchant');
        $this->actingAs($otherOwner)->get(route('finance.expenses.receipt', $expense))->assertNotFound();
        $this->actingAs($otherOwner)->delete(route('finance.expenses.destroy', $expense))->assertNotFound();
    }

    public function test_finance_and_report_totals_are_server_calculated_and_exportable(): void
    {
        [$owner, $business] = $this->merchant('Report Merchant');
        $customer = $this->customer($business, $owner, 'Report Buyer');
        $product = $this->product($business, 'Report Product', 1000, 400);
        $order = $this->order($business, $customer, $owner, 1000, 75, 25);
        $order->items()->create(['business_id' => $business->id, 'product_id' => $product->id, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => 1000, 'cost_price' => 400, 'discount' => 25, 'tax_rate' => 7.5, 'tax' => 75, 'line_total' => 1050]);
        Payment::create(['business_id' => $business->id, 'customer_id' => $customer->id, 'order_id' => $order->id, 'public_token' => Str::random(40), 'reference' => 'PAY-REPORT', 'method' => 'cash', 'currency' => 'NGN', 'amount' => 700, 'status' => 'confirmed', 'payment_date' => now(), 'recorded_by' => $owner->id]);
        $business->expenses()->create(['location_id' => $business->locations()->value('id'), 'expense_category_id' => $business->expenseCategories()->where('name', 'General')->value('id'), 'description' => 'Office item', 'amount' => 100, 'tax_amount' => 5, 'currency' => 'NGN', 'payment_method' => 'cash', 'expense_date' => today(), 'created_by' => $owner->id]);
        [$otherOwner, $otherBusiness] = $this->merchant('Hidden Report Merchant');
        $this->order($otherBusiness, null, $otherOwner, 99999);

        $this->actingAs($owner)->get(route('finance.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Overview')->where('summary.sales', 1000)->where('summary.received', 700)
            ->where('summary.expenses', 100)->where('summary.cost_of_goods', 400)->where('summary.estimated_profit', 500));
        $this->actingAs($owner)->get(route('reports.index', ['type' => 'sales-product']))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Reports/Index')->where('report.rows.0.0', 'Report Product'));
        $this->actingAs($owner)->get(route('reports.export', ['format' => 'csv', 'type' => 'sales-product']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->actingAs($owner)->get(route('reports.export', ['format' => 'pdf', 'type' => 'summary']))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_customer_crm_credit_statements_and_public_links_are_secure(): void
    {
        Mail::fake();
        [$owner, $business] = $this->merchant('CRM Merchant');
        $customer = $this->customer($business, $owner, 'Statement Buyer', 'statement@example.test', 100);
        $invoice = $this->invoice($business, $customer, $owner, 1000);
        app(PaymentService::class)->record($business, $invoice, $owner, ['amount' => 400, 'method' => 'cash', 'status' => 'confirmed']);
        $this->actingAs($owner)->post(route('customers.credit.store', $customer), ['amount' => 100, 'type' => 'credit', 'notes' => 'Loyalty credit'])->assertRedirect();

        $this->actingAs($owner)->get(route('customers.show', $customer))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Customers/Show')->where('summary.paid', 400)->where('summary.outstanding', 600)->where('summary.credit', 100));
        $this->actingAs($owner)->get(route('customers.statements.show', $customer))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Customers/Statement')->where('statement.opening_balance', 100)->where('statement.current_balance', 600)->has('statement.rows', 3));
        $this->actingAs($owner)->get(route('customers.statements.pdf', $customer))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($owner)->post(route('customers.statements.email', $customer))->assertRedirect();
        Mail::assertSent(CustomerStatementMail::class, 1);
        $this->actingAs($owner)->post(route('customers.statements.link', $customer), ['expires_in_days' => 7])->assertRedirect();
        $link = $customer->statementLinks()->latest('id')->firstOrFail();
        $this->get(route('public.statements.show', $link->public_token))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Statement')->missing('customer.email')->missing('statement.rows.0.url'));
        $this->get(route('public.statements.show', Str::random(64)))->assertNotFound();

        [$otherOwner] = $this->merchant('Other CRM Merchant');
        $this->actingAs($otherOwner)->get(route('customers.statements.show', $customer))->assertNotFound();
        $this->actingAs($otherOwner)->post(route('customers.credit.store', $customer), ['amount' => 10, 'type' => 'credit'])->assertNotFound();
    }

    public function test_invoice_reminders_send_pause_and_stop_after_full_payment(): void
    {
        Mail::fake();
        [$owner, $business] = $this->merchant('Reminder Merchant');
        $customer = $this->customer($business, $owner, 'Reminder Buyer', 'reminder@example.test');
        $invoice = $this->invoice($business, $customer, $owner, 1200, today()->addDays(5));
        $this->actingAs($owner)->post(route('invoices.reminders.store', $invoice), ['timing' => 'before_due', 'offset_days' => 2, 'channel' => 'email'])->assertRedirect();
        $schedule = $invoice->reminderSchedules()->firstOrFail();
        $this->assertSame(today()->addDays(3)->toDateString(), $schedule->scheduled_for->toDateString());
        $this->actingAs($owner)->patch(route('invoices.reminders.toggle', [$invoice, $schedule]), ['status' => 'paused'])->assertRedirect();
        $this->assertSame('paused', $schedule->fresh()->status);
        $this->actingAs($owner)->post(route('invoices.reminders.send', $invoice), ['channel' => 'email'])->assertRedirect();
        Mail::assertSent(InvoiceMail::class, 1);
        $this->assertDatabaseHas('invoice_reminder_logs', ['invoice_id' => $invoice->id, 'status' => 'sent']);
        app(PaymentService::class)->record($business, $invoice, $owner, ['amount' => 1200, 'method' => 'cash', 'status' => 'confirmed']);
        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->assertSame(0, app(InvoiceReminderService::class)->processDue());
    }

    public function test_cashier_shift_breakdown_difference_and_manager_approval_are_enforced(): void
    {
        [$owner, $business] = $this->merchant('Shift Merchant');
        $cashier = User::factory()->create();
        $role = Role::where('business_id', $business->id)->where('code', 'cashier')->firstOrFail();
        $business->users()->attach($cashier->id, ['role_id' => $role->id, 'location_id' => $business->locations()->value('id'), 'status' => 'active', 'joined_at' => now()]);
        $cashier->update(['current_business_id' => $business->id]);
        $customer = $this->customer($business, $owner, 'Shift Buyer');
        $invoice = $this->invoice($business, $customer, $owner, 500);

        $this->actingAs($cashier)->post(route('finance.shifts.open'), ['location_id' => $business->locations()->value('id'), 'opening_cash' => 100])->assertRedirect();
        $shift = $business->cashierShifts()->firstOrFail();
        app(PaymentService::class)->record($business, $invoice, $cashier, ['amount' => 500, 'method' => 'cash', 'status' => 'confirmed']);
        $this->actingAs($cashier)->patch(route('finance.shifts.close', $shift), ['actual_closing_cash' => 590, 'notes' => 'Ten naira short'])->assertRedirect();
        $this->assertSame(600.0, (float) $shift->fresh()->expected_closing_cash);
        $this->assertSame(-10.0, (float) $shift->fresh()->cash_difference);
        $this->assertSame('awaiting_approval', $shift->fresh()->status);
        $this->actingAs($cashier)->patch(route('finance.shifts.approve', $shift))->assertForbidden();
        $this->actingAs($owner)->patch(route('finance.shifts.approve', $shift))->assertRedirect();
        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertSame($owner->id, $shift->fresh()->approved_by);
    }

    public function test_stock_targets_purchases_and_alerts_use_current_location_and_tenant(): void
    {
        [$owner, $business] = $this->merchant('Stock Operations');
        $product = $this->product($business, 'Low Item', 100, 50);
        $balance = InventoryBalance::create(['business_id' => $business->id, 'location_id' => $business->locations()->value('id'), 'product_id' => $product->id, 'quantity' => 1, 'reserved_quantity' => 0, 'low_stock_threshold' => 2]);
        $this->actingAs($owner)->get(route('inventory.alerts'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Inventory/Alerts')->where('balances.0.suggested', 3));
        $this->actingAs($owner)->patch(route('inventory.targets.update', $balance), ['target_stock' => 10])->assertRedirect();
        $this->actingAs($owner)->post(route('inventory.purchases.store'), ['location_id' => $business->locations()->value('id'), 'supplier' => 'Supplier A', 'items' => [['product_id' => $product->id, 'product_variant_id' => null, 'quantity' => 4, 'unit_cost' => 50]]])->assertRedirect();
        $this->assertSame(5.0, (float) $balance->fresh()->quantity);
        $this->assertDatabaseHas('inventory_movements', ['business_id' => $business->id, 'product_id' => $product->id, 'movement_type' => 'stock_purchase']);
        $this->assertDatabaseHas('stock_purchases', ['business_id' => $business->id, 'total_amount' => 200]);

        [$otherOwner, $otherBusiness] = $this->merchant('Other Stock Operations');
        $this->actingAs($otherOwner)->patch(route('inventory.targets.update', $balance), ['target_stock' => 99])->assertNotFound();
        $this->actingAs($otherOwner)->post(route('inventory.purchases.store'), ['location_id' => $otherBusiness->locations()->value('id'), 'items' => [['product_id' => $product->id, 'product_variant_id' => null, 'quantity' => 1, 'unit_cost' => 1]]])->assertSessionHasErrors('items.0.product_id');
    }

    public function test_global_search_notifications_attention_and_staff_reports_respect_permissions(): void
    {
        [$owner, $business] = $this->merchant('Operations Merchant');
        $product = $this->product($business, 'Searchable Orange', 100, 20);
        InventoryBalance::create(['business_id' => $business->id, 'location_id' => $business->locations()->value('id'), 'product_id' => $product->id, 'quantity' => 0, 'reserved_quantity' => 0, 'low_stock_threshold' => 2]);
        $business->subscription->update(['trial_ends_at' => now()->addDays(3)]);
        $notification = $business->merchantNotifications()->create(['type' => 'low_stock', 'priority' => 'high', 'title' => 'Low stock', 'message' => 'Searchable Orange is out of stock.', 'action_url' => route('inventory.alerts')]);

        $this->actingAs($owner)->getJson(route('api.search', ['q' => 'Searchable']))->assertOk()->assertJsonPath('groups.Products.0.label', 'Searchable Orange');
        $this->actingAs($owner)->get(route('notifications.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Notifications/Index')->where('notifications.data.0.title', 'Low stock'));
        $this->actingAs($owner)->patch(route('notifications.read', $notification))->assertRedirect();
        $this->actingAs($owner)->patch(route('notifications.preferences'), ['in_app_enabled' => true, 'email_enabled' => false, 'pwa_enabled' => true, 'sound_enabled' => false, 'event_preferences' => []])->assertRedirect();
        $this->actingAs($owner)->get(route('attention.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Operations/Attention')->where('alerts.0.type', 'low_stock')->where('alerts.1.type', 'subscription_expiry'));
        $this->actingAs($owner)->get(route('staff.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Operations/Staff')->has('performance.columns', 9));

        $viewer = User::factory()->create();
        $role = Role::where('business_id', $business->id)->where('code', 'viewer')->firstOrFail();
        $business->users()->attach($viewer->id, ['role_id' => $role->id, 'status' => 'active', 'joined_at' => now()]);
        $viewer->update(['current_business_id' => $business->id]);
        $this->actingAs($viewer)->get(route('staff.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('reports.index'))->assertForbidden();

        [$otherOwner] = $this->merchant('Search Isolation Merchant');
        $this->actingAs($otherOwner)->getJson(route('api.search', ['q' => 'Searchable']))->assertOk()->assertJsonMissing(['label' => 'Searchable Orange']);
        $this->actingAs($otherOwner)->patch(route('notifications.read', $notification))->assertNotFound();
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'country' => 'NG', 'allows_pickup' => true, 'is_shipping_origin' => true, 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh(['subscription'])];
    }

    private function customer(Business $business, User $owner, string $name, ?string $email = null, float $opening = 0): Customer
    {
        return $business->customers()->create(['type' => 'individual', 'name' => $name, 'email' => $email, 'currency' => 'NGN', 'opening_balance' => $opening, 'status' => 'active', 'created_by' => $owner->id]);
    }

    private function product(Business $business, string $name, float $price, float $cost): Product
    {
        return $business->products()->create(['type' => 'physical', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'public_token' => Str::random(40), 'selling_price' => $price, 'cost_price' => $cost, 'sku' => 'KBZ-'.Str::upper(Str::random(8)), 'barcode_type' => 'code128', 'unit' => 'piece', 'tax_rate' => 0, 'low_stock_threshold' => 2, 'track_inventory' => true, 'allow_out_of_stock' => false, 'store_visible' => true, 'has_variations' => false, 'status' => 'active']);
    }

    private function invoice(Business $business, Customer $customer, User $owner, float $total, $due = null): Invoice
    {
        return $business->invoices()->create(['location_id' => $business->locations()->value('id'), 'customer_id' => $customer->id, 'public_token' => Str::random(40), 'invoice_number' => 'INV-'.Str::upper(Str::random(6)), 'issue_date' => today(), 'due_date' => $due ?? today()->addDays(7), 'currency' => 'NGN', 'subtotal' => $total, 'grand_total' => $total, 'balance_total' => $total, 'status' => 'sent', 'created_by' => $owner->id]);
    }

    private function order(Business $business, ?Customer $customer, User $owner, float $total, float $tax = 0, float $discount = 0): Order
    {
        return $business->orders()->create(['location_id' => $business->locations()->value('id'), 'customer_id' => $customer?->id, 'order_number' => 'ORD-'.Str::upper(Str::random(6)), 'public_token' => Str::random(40), 'channel' => 'pos', 'currency' => 'NGN', 'subtotal' => $total - $tax + $discount, 'discount_total' => $discount, 'tax_total' => $tax, 'grand_total' => $total, 'paid_total' => $total, 'balance_total' => 0, 'payment_status' => 'paid', 'fulfilment_status' => 'fulfilled', 'status' => 'completed', 'created_by' => $owner->id]);
    }
}
