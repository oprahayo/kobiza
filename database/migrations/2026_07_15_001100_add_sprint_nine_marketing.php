<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('timezone')->default('Africa/Lagos')->after('currency');
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->string('timezone')->nullable()->after('country');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('id');
            $table->boolean('promotional_email')->default(false);
            $table->boolean('promotional_whatsapp')->default(false);
            $table->boolean('promotional_sms')->default(false);
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('id');
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('marketing_closed_at')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('cart_id')->constrained()->nullOnDelete();
            $table->json('promotion_snapshot')->nullable();
            $table->string('marketing_token', 80)->nullable()->index();
            $table->string('referral_code', 40)->nullable()->index();
        });
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('id');
            $table->string('name')->nullable()->after('code');
            $table->boolean('one_per_customer')->default(false);
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('location_ids')->nullable();
            $table->json('segment_ids')->nullable();
            $table->json('channels')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('ended_at')->nullable();
        });

        Schema::create('customer_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('filters');
            $table->boolean('is_automatic')->default(true);
            $table->unsignedInteger('member_count')->default(0);
            $table->timestamp('last_refreshed_at')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status']);
        });
        Schema::create('customer_segment_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_segment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('source')->default('automatic');
            $table->timestamps();
            $table->unique(['customer_segment_id', 'customer_id']);
            $table->index(['business_id', 'customer_id']);
        });
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('promotion_type');
            $table->decimal('value', 14, 2)->default(0);
            $table->decimal('minimum_spend', 14, 2)->nullable();
            $table->json('conditions')->nullable();
            $table->json('rewards')->nullable();
            $table->json('channels')->nullable();
            $table->json('location_ids')->nullable();
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('segment_ids')->nullable();
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('stackable')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status', 'starts_at', 'ends_at']);
        });
        Schema::create('promotion_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code')->nullable();
            $table->string('attempt_token', 80);
            $table->string('status');
            $table->string('failure_reason')->nullable();
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->json('context')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'attempt_token']);
            $table->index(['business_id', 'coupon_id', 'customer_id', 'status'], 'promotion_redemption_lookup');
        });
        Schema::create('customer_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('communication_type');
            $table->string('channel');
            $table->boolean('granted');
            $table->string('source');
            $table->timestamp('recorded_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'customer_id', 'communication_type', 'channel'], 'consent_lookup');
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_segment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('purpose');
            $table->string('channel');
            $table->string('template')->nullable();
            $table->string('subject')->nullable();
            $table->text('message');
            $table->string('attachment_type')->nullable();
            $table->string('attachment_token', 80)->nullable();
            $table->string('status')->default('draft');
            $table->boolean('requires_approval')->default(false);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status', 'scheduled_at']);
        });
        Schema::create('campaign_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('channel');
            $table->string('destination_hash', 64);
            $table->string('provider');
            $table->string('provider_reference')->nullable();
            $table->string('status')->default('queued');
            $table->text('failure_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'customer_id', 'channel']);
            $table->index(['business_id', 'status']);
        });
        Schema::create('campaign_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_delivery_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->json('data')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['business_id', 'campaign_id', 'event_type']);
        });
        Schema::create('abandoned_cart_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->boolean('free_delivery')->default(false);
            $table->string('status')->default('eligible');
            $table->timestamp('eligible_at');
            $table->timestamp('next_reminder_at')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'cart_id']);
            $table->index(['business_id', 'status', 'next_reminder_at']);
        });
        Schema::create('abandoned_cart_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('abandoned_cart_recovery_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->string('provider_reference')->nullable();
            $table->string('status')->default('scheduled');
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['abandoned_cart_recovery_id', 'channel', 'scheduled_at'], 'cart_reminder_unique');
        });
        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('programme_type')->default('points');
            $table->decimal('earn_rate', 14, 4)->default(1);
            $table->decimal('minimum_spend', 14, 2)->default(0);
            $table->decimal('point_value', 14, 4)->default(1);
            $table->unsignedInteger('visit_target')->nullable();
            $table->unsignedInteger('stamp_target')->nullable();
            $table->unsignedInteger('expiry_days')->nullable();
            $table->json('tiers')->nullable();
            $table->json('rules')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status']);
        });
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loyalty_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->decimal('points_balance', 14, 2)->default(0);
            $table->decimal('cashback_balance', 14, 2)->default(0);
            $table->unsignedInteger('visit_count')->default(0);
            $table->unsignedInteger('stamp_count')->default(0);
            $table->string('tier')->nullable();
            $table->timestamps();
            $table->unique(['loyalty_program_id', 'customer_id']);
            $table->index(['business_id', 'customer_id']);
        });
        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loyalty_program_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('reward_type');
            $table->decimal('cost', 14, 2);
            $table->decimal('value', 14, 2)->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loyalty_reward_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('transaction_type');
            $table->decimal('points', 14, 2)->default(0);
            $table->decimal('cashback', 14, 2)->default(0);
            $table->decimal('balance_after', 14, 2)->default(0);
            $table->string('description');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'loyalty_account_id', 'created_at'], 'loyalty_transaction_lookup');
        });
        Schema::create('referral_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('reward_type')->default('points');
            $table->decimal('referrer_reward', 14, 2)->default(0);
            $table->decimal('new_customer_reward', 14, 2)->default(0);
            $table->decimal('minimum_order', 14, 2)->default(0);
            $table->unsignedInteger('refund_wait_days')->default(0);
            $table->json('fraud_rules')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('referral_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('referrer_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('referred_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('qualifying_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('referral_code', 40);
            $table->string('status')->default('shared');
            $table->string('fraud_status')->default('clear');
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('reward_available_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'referral_code']);
            $table->unique(['referral_program_id', 'referred_customer_id']);
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('review_type');
            $table->unsignedTinyInteger('rating');
            $table->text('review_text')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('verified_purchase')->default(false);
            $table->string('status')->default('pending');
            $table->text('merchant_reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'product_id', 'review_type'], 'review_purchase_unique');
            $table->index(['business_id', 'status', 'rating']);
        });
        Schema::create('product_alert_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('alert_type');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->decimal('target_price', 14, 2)->nullable();
            $table->string('status')->default('waiting');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'product_id', 'product_variant_id', 'status'], 'product_alert_lookup');
        });
        Schema::create('marketing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('venue');
            $table->unsignedInteger('capacity')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('sales_start_at')->nullable();
            $table->timestamp('sales_end_at')->nullable();
            $table->boolean('allows_service_point_reservations')->default(false);
            $table->boolean('allows_reentry')->default(false);
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status', 'starts_at']);
        });
        Schema::create('event_ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('price', 14, 2);
            $table->decimal('deposit', 14, 2)->default(0);
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('event_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_ticket_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_point_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('reference');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('total', 14, 2);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['business_id', 'reference']);
        });
        Schema::create('event_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_ticket_type_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('ticket_number');
            $table->string('status')->default('valid');
            $table->unsignedInteger('check_in_count')->default(0);
            $table->timestamp('last_checked_in_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'ticket_number']);
        });
        Schema::create('event_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('scan_source');
            $table->string('result');
            $table->foreignId('checked_in_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('checked_in_at');
            $table->timestamps();
            $table->unique(['business_id', 'idempotency_key']);
        });
        Schema::create('marketing_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('referral_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attribution_token', 80);
            $table->string('source');
            $table->string('medium')->nullable();
            $table->timestamp('first_touch_at');
            $table->timestamp('converted_at')->nullable();
            $table->decimal('revenue', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['business_id', 'attribution_token']);
        });
        Schema::create('social_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('asset_type');
            $table->string('subject_type');
            $table->string('subject_token', 80);
            $table->string('headline');
            $table->text('message')->nullable();
            $table->json('brand_snapshot');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'asset_type']);
        });

        DB::table('customers')->whereNull('public_token')->orderBy('id')->eachById(fn ($row) => DB::table('customers')->where('id', $row->id)->update(['public_token' => Str::random(40)]));
        DB::table('carts')->whereNull('public_token')->orderBy('id')->eachById(fn ($row) => DB::table('carts')->where('id', $row->id)->update(['public_token' => Str::random(40), 'last_activity_at' => $row->updated_at]));
        DB::table('coupons')->whereNull('public_token')->orderBy('id')->eachById(fn ($row) => DB::table('coupons')->where('id', $row->id)->update(['public_token' => Str::random(40)]));

        $this->seedPermissions();
    }

    private function seedPermissions(): void
    {
        $definitions = [
            ['view_marketing_reports', 'View marketing reports', 'reports'],
            ['manage_promotions', 'Manage promotions', 'marketing'],
            ['manage_coupons', 'Manage coupons', 'marketing'],
            ['manage_campaigns', 'Manage campaigns', 'marketing'],
            ['export_customers', 'Export customer contacts', 'marketing'],
            ['manage_loyalty', 'Manage loyalty', 'marketing'],
            ['manage_referrals', 'Manage referrals', 'marketing'],
            ['manage_reviews', 'Manage reviews', 'marketing'],
            ['manage_events', 'Manage events and check-ins', 'marketing'],
        ];
        foreach ($definitions as [$code, $name, $group]) {
            $permissionId = DB::table('permissions')->where('code', $code)->value('id');
            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId(compact('code', 'name', 'group') + ['created_at' => now(), 'updated_at' => now()]);
            }
            $roles = match ($code) {
                'view_marketing_reports' => ['owner', 'administrator', 'manager', 'accountant'],
                'export_customers' => ['owner', 'administrator', 'manager'],
                'manage_reviews', 'manage_events' => ['owner', 'administrator', 'manager', 'sales_officer'],
                default => ['owner', 'administrator', 'manager'],
            };
            foreach (DB::table('roles')->whereIn('code', $roles)->pluck('id') as $roleId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    public function down(): void
    {
        foreach (['social_assets', 'marketing_attributions', 'event_checkins', 'event_tickets', 'event_reservations', 'event_ticket_types', 'marketing_events', 'product_alert_requests', 'reviews', 'referrals', 'referral_programs', 'loyalty_transactions', 'loyalty_rewards', 'loyalty_accounts', 'loyalty_programs', 'abandoned_cart_reminders', 'abandoned_cart_recoveries', 'campaign_events', 'campaign_deliveries', 'campaigns', 'customer_consents', 'promotion_redemptions', 'promotions', 'customer_segment_memberships', 'customer_segments'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['public_token', 'name', 'one_per_customer', 'product_ids', 'category_ids', 'location_ids', 'segment_ids', 'channels', 'paused_at', 'ended_at']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['promotion_snapshot', 'marketing_token', 'referral_code']);
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'contact_name', 'contact_email', 'contact_phone', 'last_activity_at', 'marketing_closed_at']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'promotional_email', 'promotional_whatsapp', 'promotional_sms']);
        });
        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn('timezone'));
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('timezone'));
    }
};
