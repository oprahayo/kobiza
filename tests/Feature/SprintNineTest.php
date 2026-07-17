<?php

namespace Tests\Feature;

use App\Models\AbandonedCartReminder;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\CustomerSegment;
use App\Models\EventTicket;
use App\Models\InventoryBalance;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use App\Models\MarketingEvent;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductAlertRequest;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\ReferralProgram;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use App\Services\AbandonedCartService;
use App\Services\BusinessProvisioner;
use App\Services\CampaignService;
use App\Services\ConsentService;
use App\Services\CustomerSegmentService;
use App\Services\EventService;
use App\Services\InvoiceService;
use App\Services\LoyaltyService;
use App\Services\PaymentService;
use App\Services\ProductAlertService;
use App\Services\PromotionService;
use App\Services\ReferralService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class SprintNineTest extends TestCase
{
    use RefreshDatabase;

    public function test_promotions_and_coupons_are_calculated_by_the_central_sales_service(): void
    {
        [$owner, $business, $location] = $this->merchant('Promotion Merchant');
        $customer = $this->customer($business, 'Promo Customer');
        $product = $this->product($business, $owner, $location, 'Orange Juice', 1000, 20);
        Promotion::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Store 10%', 'promotion_type' => 'percentage', 'value' => 10, 'channels' => ['store'], 'status' => 'active', 'created_by' => $owner->id]);
        $coupon = $business->coupons()->create(['public_token' => Str::random(40), 'code' => 'SAVE100', 'discount_type' => 'fixed', 'discount_value' => 100, 'minimum_order' => 500, 'usage_limit' => 2, 'one_per_customer' => true, 'channels' => ['store'], 'status' => 'active', 'created_by' => $owner->id]);

        $order = app(SalesService::class)->createManualOrder($business, $owner, ['customer_id' => $customer->id, 'location_id' => $location->id, 'channel' => 'store', 'coupon_code' => 'SAVE100', 'promotion_attempt_token' => 'promo-order-1', 'items' => [['product_id' => $product->id, 'quantity' => 2]]]);
        $this->assertSame(2000.0, (float) $order->subtotal);
        $this->assertSame(300.0, (float) $order->discount_total);
        $this->assertSame(1700.0, (float) $order->grand_total);
        $this->assertSame($coupon->id, $order->coupon_id);
        $this->assertDatabaseCount('promotion_redemptions', 2);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertCount(2, $order->promotion_snapshot);

        $this->expectException(ValidationException::class);
        app(SalesService::class)->createManualOrder($business, $owner, ['customer_id' => $customer->id, 'location_id' => $location->id, 'channel' => 'store', 'coupon_code' => 'SAVE100', 'promotion_attempt_token' => 'promo-order-2', 'items' => [['product_id' => $product->id, 'quantity' => 1]]]);
    }

    public function test_coupon_attempts_and_tenant_restrictions_are_recorded_without_leaking(): void
    {
        [$owner, $business, $location] = $this->merchant('Coupon Merchant');
        $product = $this->product($business, $owner, $location, 'Coffee', 500, 10);
        $service = app(PromotionService::class);
        try {
            $service->validateCoupon($business, null, $location, 'store', [['product_id' => $product->id, 'category_id' => null, 'quantity' => 1, 'unit_price' => 500]], 500, 'MISSING', 'coupon-missing-1', now());
        } catch (ValidationException) {
        }
        $this->assertDatabaseHas('promotion_redemptions', ['business_id' => $business->id, 'attempt_token' => 'coupon-missing-1', 'status' => 'rejected']);

        [$otherOwner, $otherBusiness, $otherLocation] = $this->merchant('Other Coupon Merchant');
        $otherProduct = $this->product($otherBusiness, $otherOwner, $otherLocation, 'Other Coffee', 500, 10);
        $business->coupons()->create(['public_token' => Str::random(40), 'code' => 'PRIVATE', 'discount_type' => 'fixed', 'discount_value' => 50, 'status' => 'active']);
        $this->expectException(ValidationException::class);
        $service->validateCoupon($otherBusiness, null, $otherLocation, 'store', [['product_id' => $otherProduct->id, 'quantity' => 1, 'unit_price' => 500]], 500, 'PRIVATE', 'cross-tenant-coupon', now());
    }

    public function test_segments_consent_campaign_sending_and_opt_out_are_idempotent(): void
    {
        [$owner, $business] = $this->merchant('Campaign Merchant');
        $included = $this->customer($business, 'Included', 'included@example.test');
        $excluded = $this->customer($business, 'Excluded', 'excluded@example.test');
        Order::create($this->orderData($business, $included, 12000));
        Order::create($this->orderData($business, $excluded, 1000, 'ORD-LOW'));
        app(ConsentService::class)->record($business, $included, 'promotional', 'email', true, 'checkout');
        app(ConsentService::class)->record($business, $excluded, 'promotional', 'email', true, 'checkout');
        $segment = CustomerSegment::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'High spenders', 'filters' => [['field' => 'spending', 'operator' => 'at_least', 'value' => 5000]], 'status' => 'active', 'created_by' => $owner->id]);
        app(CustomerSegmentService::class)->refresh($business, $segment);
        $this->assertSame(1, $segment->fresh()->member_count);
        $campaign = Campaign::create(['business_id' => $business->id, 'customer_segment_id' => $segment->id, 'public_token' => Str::random(40), 'name' => 'VIP offer', 'purpose' => 'promotion', 'channel' => 'email', 'message' => 'A safe VIP message', 'status' => 'draft', 'created_by' => $owner->id]);
        $service = app(CampaignService::class);
        $this->assertSame(1, $service->send($business, $campaign, $owner));
        $this->assertSame(0, $service->send($business, $campaign->fresh()->update(['status' => 'draft']) ? $campaign->fresh() : $campaign, $owner));
        $this->assertDatabaseCount('campaign_deliveries', 1);
        $delivery = CampaignDelivery::firstOrFail();
        $this->post(route('public.campaign.opt-out', $delivery->public_token))->assertRedirect();
        $this->assertFalse($included->fresh()->promotional_email);
        $this->assertNotNull($delivery->fresh()->opted_out_at);
    }

    public function test_abandoned_cart_recovery_stops_reminders_after_order_completion(): void
    {
        [$owner, $business, $location] = $this->merchant('Recovery Merchant');
        $customer = $this->customer($business, 'Recovery Customer');
        $cart = Cart::create(['business_id' => $business->id, 'location_id' => $location->id, 'customer_id' => $customer->id, 'channel' => 'store', 'currency' => 'NGN', 'grand_total' => 2500, 'status' => 'active', 'contact_email' => $customer->email, 'last_activity_at' => now()->subHours(2)]);
        $service = app(AbandonedCartService::class);
        $this->assertSame(1, $service->identify($business, 30));
        $recovery = $cart->abandonedRecovery()->firstOrFail();
        AbandonedCartReminder::create(['business_id' => $business->id, 'abandoned_cart_recovery_id' => $recovery->id, 'channel' => 'email', 'status' => 'scheduled', 'scheduled_at' => now()->addHour()]);
        $order = Order::create($this->orderData($business, $customer, 2500, 'ORD-RECOVER') + ['cart_id' => $cart->id]);
        $service->recover($business, $order);
        $this->assertSame('recovered', $recovery->fresh()->status);
        $this->assertSame('cancelled', $recovery->reminders()->first()->status);
        $this->assertSame(0, $service->identify($business, 30));
    }

    public function test_loyalty_earning_is_idempotent_and_refunds_reverse_rewards(): void
    {
        [$owner, $business] = $this->merchant('Loyalty Merchant');
        $customer = $this->customer($business, 'Loyal Customer');
        LoyaltyProgram::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Points', 'programme_type' => 'points', 'earn_rate' => 0.1, 'minimum_spend' => 0, 'point_value' => 1, 'status' => 'active', 'created_by' => $owner->id]);
        $order = Order::create($this->orderData($business, $customer, 1000));
        $service = app(LoyaltyService::class);
        $service->awardPaidOrder($business, $order);
        $service->awardPaidOrder($business, $order);
        $account = $customer->loyaltyAccounts()->firstOrFail();
        $this->assertSame(100.0, (float) $account->points_balance);
        $this->assertSame(1, $account->transactions()->count());
        $service->reverseOrder($business, $order);
        $service->reverseOrder($business, $order);
        $this->assertSame(0.0, (float) $account->fresh()->points_balance);
        $this->assertSame(2, $account->transactions()->count());
        $transaction = LoyaltyTransaction::where('transaction_type', 'earn')->firstOrFail();
        $transaction->points = 999;
        $this->assertFalse($transaction->save());
    }

    public function test_referral_reward_waits_for_paid_order_and_refund_window(): void
    {
        [$owner, $business] = $this->merchant('Referral Merchant');
        $referrer = $this->customer($business, 'Referrer');
        $newCustomer = $this->customer($business, 'New Customer');
        LoyaltyProgram::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Points', 'programme_type' => 'points', 'earn_rate' => 1, 'minimum_spend' => 0, 'point_value' => 1, 'status' => 'active', 'created_by' => $owner->id]);
        $program = ReferralProgram::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Refer friends', 'reward_type' => 'points', 'referrer_reward' => 100, 'new_customer_reward' => 50, 'minimum_order' => 500, 'refund_wait_days' => 2, 'status' => 'active', 'created_by' => $owner->id]);
        $referral = app(ReferralService::class)->code($business, $program, $referrer);
        $order = Order::create($this->orderData($business, $newCustomer, 1000) + ['referral_code' => $referral->referral_code]);
        app(ReferralService::class)->qualifyPaidOrder($business, $order);
        $this->assertSame('qualified', $referral->fresh()->status);
        app(ReferralService::class)->release($business, $referral->fresh());
        $this->assertSame('qualified', $referral->fresh()->status);
        $referral->update(['reward_available_at' => now()->subMinute()]);
        app(ReferralService::class)->release($business, $referral->fresh());
        $this->assertSame('rewarded', $referral->fresh()->status);
        $this->assertSame(100.0, (float) $referrer->loyaltyAccounts()->first()->points_balance);
        $this->assertSame(50.0, (float) $newCustomer->loyaltyAccounts()->first()->points_balance);
    }

    public function test_verified_reviews_are_sanitized_immutable_moderated_and_tenant_scoped(): void
    {
        [$owner, $business, $location] = $this->merchant('Review Merchant');
        $customer = $this->customer($business, 'Reviewer');
        $product = $this->product($business, $owner, $location, 'Reviewed Meal', 2000, 5);
        $order = Order::create($this->orderData($business, $customer, 2000));
        $order->items()->create(['business_id' => $business->id, 'product_id' => $product->id, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => 2000, 'cost_price' => 1000, 'discount' => 0, 'tax_rate' => 0, 'tax' => 0, 'line_total' => 2000]);
        $this->post(route('public.reviews.store', $order->public_token), ['review_type' => 'product', 'product_id' => $product->id, 'rating' => 5, 'review_text' => '<script>alert(1)</script>Excellent'])->assertRedirect();
        $review = Review::firstOrFail();
        $this->assertTrue($review->verified_purchase);
        $this->assertStringNotContainsString('<script>', $review->review_text);
        $this->actingAs($owner)->patch(route('marketing.reviews.moderate', $review->public_token), ['status' => 'published'])->assertRedirect();
        $review->rating = 1;
        $this->expectException(LogicException::class);
        $review->save();
    }

    public function test_variation_alerts_send_once_and_record_campaign_activity(): void
    {
        [$owner, $business, $location] = $this->merchant('Alert Merchant');
        $product = $this->product($business, $owner, $location, 'Restocked Shirt', 8000, 0, true);
        $variant = ProductVariant::create(['business_id' => $business->id, 'product_id' => $product->id, 'name' => 'Large', 'sku' => 'SHIRT-L', 'selling_price' => 8000, 'status' => 'active']);
        InventoryBalance::create(['business_id' => $business->id, 'location_id' => $location->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 3, 'reserved_quantity' => 0]);
        ProductAlertRequest::create(['business_id' => $business->id, 'product_id' => $product->id, 'product_variant_id' => $variant->id, 'public_token' => Str::random(40), 'alert_type' => 'restock', 'email' => 'alert@example.test', 'status' => 'waiting']);
        $service = app(ProductAlertService::class);
        $this->assertSame(1, $service->process($business));
        $this->assertSame(0, $service->process($business));
        $this->assertDatabaseHas('campaign_events', ['business_id' => $business->id, 'event_type' => 'product_alert_sent']);
        $this->assertDatabaseCount('campaign_deliveries', 1);
    }

    public function test_event_tickets_use_secure_scan_resolution_and_reentry_rules(): void
    {
        [$owner, $business, $location] = $this->merchant('Event Merchant');
        $event = MarketingEvent::create(['business_id' => $business->id, 'location_id' => $location->id, 'public_token' => Str::random(40), 'name' => 'Kobiza Night', 'venue' => 'Main Hall', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(5), 'sales_start_at' => now()->subDay(), 'sales_end_at' => now()->addHour(), 'allows_reentry' => false, 'status' => 'published', 'created_by' => $owner->id]);
        $type = $event->ticketTypes()->create(['business_id' => $business->id, 'name' => 'Regular', 'price' => 5000, 'deposit' => 0, 'capacity' => 2, 'status' => 'active']);
        $reservation = app(EventService::class)->reserve($business, $event, $type, ['name' => 'Ticket Guest', 'email' => 'ticket@example.test', 'quantity' => 1]);
        $ticket = $reservation->tickets->first();
        $this->actingAs($owner)->postJson(route('api.scans.resolve'), ['barcode_value' => $ticket->public_token, 'barcode_format' => 'qr_code', 'scan_source' => 'web_camera', 'timestamp' => now()->toISOString(), 'location_id' => $location->id, 'mode' => 'event'])->assertOk()->assertJsonPath('match.event_ticket.ticket_number', $ticket->ticket_number);
        $first = app(EventService::class)->checkIn($business, $owner, $ticket->public_token, 'web_camera', 'checkin-1', $location->id);
        $this->assertSame('accepted', $first['result']);
        $again = app(EventService::class)->checkIn($business, $owner, $ticket->public_token, 'keyboard', 'checkin-2', $location->id);
        $this->assertSame('already_used', $again['result']);
        $duplicate = app(EventService::class)->checkIn($business, $owner, $ticket->public_token, 'keyboard', 'checkin-1', $location->id);
        $this->assertSame('accepted', $duplicate['result']);
        $this->assertSame(1, EventTicket::find($ticket->id)->check_in_count);
        [$otherOwner, $otherBusiness, $otherLocation] = $this->merchant('Other Event Merchant');
        $this->actingAs($otherOwner)->postJson(route('api.scans.resolve'), ['barcode_value' => $ticket->public_token, 'barcode_format' => 'qr_code', 'scan_source' => 'keyboard', 'timestamp' => now()->toISOString(), 'location_id' => $otherLocation->id, 'mode' => 'event'])->assertNotFound();
    }

    public function test_event_deposit_uses_the_central_order_invoice_payment_and_receipt_flow(): void
    {
        [$owner, $business, $location] = $this->merchant('Deposit Event Merchant');
        $event = MarketingEvent::create(['business_id' => $business->id, 'location_id' => $location->id, 'public_token' => Str::random(40), 'name' => 'Kobiza Food Fair', 'venue' => 'Main Hall', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'sales_start_at' => now()->subHour(), 'sales_end_at' => now()->addHours(12), 'status' => 'published', 'created_by' => $owner->id]);
        $type = $event->ticketTypes()->create(['business_id' => $business->id, 'name' => 'Weekend pass', 'price' => 5000, 'deposit' => 1000, 'capacity' => 10, 'status' => 'active']);
        Promotion::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Event deposit 10%', 'promotion_type' => 'percentage', 'value' => 10, 'channels' => ['store'], 'status' => 'active', 'created_by' => $owner->id]);

        $reservation = app(EventService::class)->reserve($business, $event, $type, ['name' => 'Deposit Guest', 'email' => 'deposit@example.test', 'quantity' => 2]);

        $this->assertSame('awaiting_deposit', $reservation->status);
        $this->assertSame(10000.0, (float) $reservation->total);
        $this->assertNotNull($reservation->order);
        $this->assertSame(1800.0, (float) $reservation->order->grand_total);
        $this->assertSame(1800.0, (float) $reservation->order->invoice->balance_total);
        $this->assertDatabaseCount('event_tickets', 0);

        $payment = app(PaymentService::class)->record($business, $reservation->order->invoice, $owner, ['amount' => 1800, 'method' => 'cash', 'status' => 'confirmed']);

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertSame(1800.0, (float) $reservation->fresh()->paid_total);
        $this->assertSame(2, $reservation->tickets()->count());
        $this->assertNotNull($payment->receipt);
        $this->assertSame('paid', $reservation->order->fresh()->payment_status);
        app(EventService::class)->confirmPaidOrder($business, $reservation->order->fresh());
        $this->assertSame(2, $reservation->tickets()->count());
    }

    public function test_paid_campaign_order_records_attribution_and_permissions_protect_marketing(): void
    {
        [$owner, $business, $location] = $this->merchant('Attribution Merchant');
        $customer = $this->customer($business, 'Attributed', 'attributed@example.test');
        $product = $this->product($business, $owner, $location, 'Campaign Product', 3000, 5);
        $campaign = Campaign::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Campaign', 'purpose' => 'promotion', 'channel' => 'email', 'message' => 'Buy now', 'status' => 'sent', 'created_by' => $owner->id]);
        $delivery = CampaignDelivery::create(['business_id' => $business->id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'public_token' => Str::random(40), 'channel' => 'email', 'destination_hash' => hash('sha256', $customer->email), 'provider' => 'mock', 'status' => 'delivered', 'sent_at' => now(), 'delivered_at' => now()]);
        $order = app(SalesService::class)->createManualOrder($business, $owner, ['customer_id' => $customer->id, 'location_id' => $location->id, 'channel' => 'store', 'marketing_token' => $delivery->public_token, 'items' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $invoice = app(InvoiceService::class)->createFromOrder($business, $order);
        app(PaymentService::class)->record($business, $invoice, $owner, ['amount' => $invoice->balance_total, 'method' => 'cash', 'status' => 'confirmed']);
        $this->assertDatabaseHas('marketing_attributions', ['business_id' => $business->id, 'campaign_id' => $campaign->id, 'order_id' => $order->id, 'revenue' => 3000]);
        $this->actingAs($owner)->get(route('marketing.index'))->assertOk();
        $this->actingAs($owner)->get(route('marketing.reports.export', 'csv'))->assertOk();
        $viewer = User::factory()->create(['current_business_id' => $business->id]);
        $role = Role::where('business_id', $business->id)->where('code', 'viewer')->firstOrFail();
        $business->users()->attach($viewer->id, ['role_id' => $role->id, 'status' => 'active', 'joined_at' => now()]);
        $this->actingAs($viewer)->get(route('marketing.index'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'receipt.generated']);
    }

    public function test_scheduled_campaigns_and_consented_abandoned_cart_reminders_are_processed_once(): void
    {
        [$owner, $business, $location] = $this->merchant('Automation Merchant');
        $customer = $this->customer($business, 'Automation Customer');
        app(ConsentService::class)->record($business, $customer, 'promotional', 'email', true, 'checkout');
        $campaign = Campaign::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'Scheduled offer', 'purpose' => 'promotion', 'channel' => 'email', 'message' => 'A scheduled message', 'status' => 'scheduled', 'scheduled_at' => now()->subMinute(), 'created_by' => $owner->id]);

        $campaigns = app(CampaignService::class);
        $this->assertSame(1, $campaigns->processScheduled());
        $this->assertSame(0, $campaigns->processScheduled());
        $this->assertSame('sent', $campaign->fresh()->status);

        $cart = Cart::create(['business_id' => $business->id, 'location_id' => $location->id, 'customer_id' => $customer->id, 'channel' => 'store', 'currency' => 'NGN', 'grand_total' => 3500, 'status' => 'active', 'contact_email' => $customer->email, 'last_activity_at' => now()->subHours(2)]);
        $abandoned = app(AbandonedCartService::class);
        $this->assertSame(1, $abandoned->identify($business));
        $cart->abandonedRecovery()->update(['next_reminder_at' => now()->subMinute()]);
        $this->assertSame(1, $abandoned->processDue($business));
        $this->assertDatabaseHas('abandoned_cart_reminders', ['business_id' => $business->id, 'status' => 'delivered']);
    }

    public function test_loyalty_and_referral_qr_codes_are_secure_and_tenant_scoped(): void
    {
        [$owner, $business] = $this->merchant('QR Merchant');
        $customer = $this->customer($business, 'QR Customer');
        $program = LoyaltyProgram::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'QR Rewards', 'programme_type' => 'points', 'earn_rate' => 1, 'minimum_spend' => 0, 'point_value' => 1, 'status' => 'active', 'created_by' => $owner->id]);
        $account = LoyaltyAccount::create(['business_id' => $business->id, 'loyalty_program_id' => $program->id, 'customer_id' => $customer->id, 'public_token' => Str::random(40), 'points_balance' => 250]);
        $referralProgram = ReferralProgram::create(['business_id' => $business->id, 'public_token' => Str::random(40), 'name' => 'QR Referrals', 'reward_type' => 'points', 'referrer_reward' => 20, 'new_customer_reward' => 10, 'minimum_order' => 0, 'refund_wait_days' => 0, 'status' => 'active', 'created_by' => $owner->id]);
        $referral = app(ReferralService::class)->code($business, $referralProgram, $customer);

        $this->actingAs($owner)->get(route('marketing.loyalty.accounts.qr', $account->public_token))->assertOk()->assertHeader('content-type', 'image/svg+xml');
        $this->actingAs($owner)->get(route('marketing.referrals.codes.qr', $referral->public_token))->assertOk()->assertHeader('content-type', 'image/svg+xml');
        $this->get(route('public.loyalty.show', $account->public_token))->assertOk();

        [$otherOwner] = $this->merchant('Other QR Merchant');
        $this->actingAs($otherOwner)->get(route('marketing.loyalty.accounts.qr', $account->public_token))->assertNotFound();
        $this->actingAs($otherOwner)->get(route('marketing.referrals.codes.qr', $referral->public_token))->assertNotFound();
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $location = $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'address' => '1 Kobiza Road', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'NG', 'timezone' => 'Africa/Lagos', 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh(), $location];
    }

    private function customer($business, string $name, ?string $email = null): Customer
    {
        return $business->customers()->create(['name' => $name, 'email' => $email ?: Str::slug($name).'@example.test', 'phone' => fake()->unique()->numerify('080########'), 'type' => 'individual', 'currency' => 'NGN', 'status' => 'active']);
    }

    private function product($business, User $owner, $location, string $name, float $price, float $stock, bool $variations = false): Product
    {
        $product = Product::create(['business_id' => $business->id, 'type' => 'physical', 'inventory_type' => 'resale_product', 'name' => $name, 'slug' => Str::slug($name), 'public_token' => Str::random(40), 'selling_price' => $price, 'cost_price' => $price / 2, 'sku' => Str::upper(Str::slug($name, '-')), 'barcode_type' => 'code128', 'track_inventory' => true, 'allow_out_of_stock' => false, 'store_visible' => true, 'has_variations' => $variations, 'status' => 'active', 'created_by' => $owner->id]);
        if (! $variations) {
            InventoryBalance::create(['business_id' => $business->id, 'location_id' => $location->id, 'product_id' => $product->id, 'quantity' => $stock, 'reserved_quantity' => 0]);
        }

        return $product;
    }

    private function orderData($business, Customer $customer, float $total, string $number = 'ORD-MKT'): array
    {
        return ['business_id' => $business->id, 'location_id' => $business->locations()->first()->id, 'customer_id' => $customer->id, 'order_number' => $number, 'public_token' => Str::random(40), 'channel' => 'store', 'currency' => 'NGN', 'subtotal' => $total, 'discount_total' => 0, 'tax_total' => 0, 'shipping_total' => 0, 'grand_total' => $total, 'paid_total' => $total, 'balance_total' => 0, 'payment_status' => 'paid', 'fulfilment_status' => 'fulfilled', 'status' => 'completed'];
    }
}
