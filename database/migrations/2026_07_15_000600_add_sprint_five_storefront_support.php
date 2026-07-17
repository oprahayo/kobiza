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
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status')->default('published');
            $table->string('theme')->default('essential');
            $table->string('brand_color', 20)->default('#FE6207');
            $table->string('whatsapp')->nullable();
            $table->string('address')->nullable();
            $table->boolean('online_only')->default(false);
            $table->boolean('delivery_enabled')->default(false);
            $table->boolean('pickup_enabled')->default(true);
            $table->boolean('paystack_enabled')->default(true);
            $table->boolean('bank_transfer_enabled')->default(true);
            $table->boolean('pay_at_pickup_enabled')->default(false);
            $table->boolean('cash_on_delivery_enabled')->default(false);
            $table->unsignedSmallInteger('reservation_minutes')->default(30);
            $table->string('announcement')->nullable();
            $table->string('product_card_style')->default('standard');
            $table->json('homepage_sections')->nullable();
            $table->json('policies')->nullable();
            $table->timestamps();
        });

        Schema::create('store_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->longText('content')->nullable();
            $table->string('status')->default('published');
            $table->timestamps();
            $table->unique(['business_id', 'slug']);
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type')->default('flat');
            $table->string('country', 2)->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('zone_name')->nullable();
            $table->decimal('rate', 14, 2)->default(0);
            $table->decimal('free_shipping_threshold', 14, 2)->nullable();
            $table->string('estimated_delivery')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->index(['business_id', 'status', 'type']);
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('pickup_hours')->nullable();
            $table->text('pickup_instructions')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique();
            $table->string('payment_method')->nullable();
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('stock_finalized_at')->nullable();
        });

        Schema::create('fulfilments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('shipping_rate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('method');
            $table->string('status')->default('pending');
            $table->string('recipient_name');
            $table->string('recipient_phone')->nullable();
            $table->string('address_line')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('shipping_provider')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status']);
        });

        Schema::create('qr_scan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('qr_type');
            $table->string('scannable_type');
            $table->unsignedBigInteger('scannable_id');
            $table->string('session_token', 64)->nullable();
            $table->string('referrer_host')->nullable();
            $table->string('device_category', 20)->nullable();
            $table->timestamp('added_to_cart_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'qr_type', 'created_at']);
            $table->index(['scannable_type', 'scannable_id']);
        });

        Schema::create('merchant_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('message');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'read_at', 'created_at']);
        });

        DB::table('businesses')->orderBy('id')->each(function ($business) {
            DB::table('store_settings')->insert([
                'business_id' => $business->id,
                'name' => $business->name,
                'whatsapp' => $business->whatsapp,
                'address' => $business->address ?? null,
                'brand_color' => $business->brand_color ?: '#FE6207',
                'status' => 'published',
                'theme' => 'essential',
                'online_only' => false,
                'delivery_enabled' => false,
                'pickup_enabled' => true,
                'paystack_enabled' => true,
                'bank_transfer_enabled' => true,
                'pay_at_pickup_enabled' => false,
                'cash_on_delivery_enabled' => false,
                'reservation_minutes' => 30,
                'homepage_sections' => json_encode(['search', 'categories', 'catalogue', 'store_info']),
                'policies' => json_encode([
                    'delivery' => 'Delivery timing and charges are confirmed at checkout.',
                    'returns' => 'Contact the merchant before returning an item.',
                    'privacy' => 'Customer details are used only to process and fulfil orders.',
                    'terms' => 'Orders are subject to product availability and payment confirmation.',
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        DB::table('orders')->whereNull('public_token')->orderBy('id')->each(function ($order) {
            DB::table('orders')->where('id', $order->id)->update(['public_token' => Str::random(40)]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_notifications');
        Schema::dropIfExists('qr_scan_events');
        Schema::dropIfExists('fulfilments');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'payment_method', 'reservation_expires_at', 'stock_finalized_at']);
        });
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['pickup_hours', 'pickup_instructions']);
        });
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('store_pages');
        Schema::dropIfExists('store_settings');
    }
};
