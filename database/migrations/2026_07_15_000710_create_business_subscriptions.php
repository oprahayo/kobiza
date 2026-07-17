<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan_name')->default('Trial');
            $table->string('status')->default('trial');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('renews_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
        DB::table('businesses')->get(['id'])->each(fn ($business) => DB::table('business_subscriptions')->insert([
            'business_id' => $business->id, 'plan_name' => 'Trial', 'status' => 'trial', 'trial_ends_at' => now()->addDays(14), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('business_subscriptions');
    }
};
