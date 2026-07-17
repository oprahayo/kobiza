<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospitality_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('template')->default('restaurant');
            $table->boolean('allow_pay_later')->default(true);
            $table->boolean('auto_assign_staff')->default(true);
            $table->boolean('order_sound_default')->default(true);
            $table->json('opening_hours')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('venue_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['business_id', 'location_id', 'name']);
        });

        Schema::create('preparation_stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type')->default('general');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('service_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venue_area_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('type');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('status')->default('available');
            $table->timestamps();
            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'location_id', 'status']);
        });

        Schema::create('service_point_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('status')->default('available');
            $table->timestamps();
            $table->unique(['service_point_id', 'code']);
        });

        Schema::create('service_point_qr_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->unsignedBigInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('service_point_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('waiter');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['service_point_id', 'user_id']);
        });

        Schema::create('table_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->unsignedSmallInteger('guest_count')->default(1);
            $table->string('status')->default('open');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('balance_total', 14, 2)->default(0);
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'service_point_id', 'status']);
        });

        Schema::create('table_session_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('guest_token', 40)->unique();
            $table->timestamps();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('preparation_station_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('preparation_station_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('table_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_point_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hospitality_status')->nullable();
            $table->index(['business_id', 'hospitality_status']);
        });

        Schema::create('order_station_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('preparation_station_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('new');
            $table->timestamp('routed_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->unique(['order_item_id', 'preparation_station_id']);
        });

        Schema::create('staff_order_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('message');
            $table->json('data')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'user_id', 'seen_at']);
        });

        Schema::create('waiter_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_type');
            $table->string('status')->default('new');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status', 'created_at']);
        });

        Schema::create('service_point_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type');
            $table->json('data')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'service_point_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_point_events');
        Schema::dropIfExists('waiter_requests');
        Schema::dropIfExists('staff_order_alerts');
        Schema::dropIfExists('order_station_routes');
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('table_session_id'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_point_id'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('hospitality_status'));
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('preparation_station_id'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropConstrainedForeignId('preparation_station_id'));
        Schema::dropIfExists('table_session_guests');
        Schema::dropIfExists('table_sessions');
        Schema::dropIfExists('service_point_assignments');
        Schema::dropIfExists('service_point_qr_codes');
        Schema::dropIfExists('service_point_seats');
        Schema::dropIfExists('service_points');
        Schema::dropIfExists('preparation_stations');
        Schema::dropIfExists('venue_areas');
        Schema::dropIfExists('hospitality_profiles');
    }
};
