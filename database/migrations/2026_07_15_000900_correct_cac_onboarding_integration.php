<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('registration_status')->default('unregistered')->after('cac_registered');
            $table->date('cac_registration_date')->nullable()->after('cac_verified_at');
            $table->text('cac_registered_address')->nullable()->after('cac_registration_date');
            $table->string('cac_business_status')->nullable()->after('cac_registered_address');
            $table->text('line_of_business')->nullable()->after('cac_business_status');
            $table->string('cac_ownership_status')->default('not_started')->after('line_of_business');
            $table->timestamp('cac_ownership_verified_at')->nullable()->after('cac_ownership_status');
            $table->json('unregistered_restrictions')->nullable()->after('cac_ownership_verified_at');
            $table->timestamp('cac_upgraded_at')->nullable()->after('unregistered_restrictions');
        });

        Schema::create('onboarding_cac_lookups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('confirmed_business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('public_reference', 40)->unique();
            $table->string('entity_type', 40);
            $table->string('query_hash', 64);
            $table->string('provider');
            $table->string('provider_mode', 20);
            $table->string('status');
            $table->text('verified_details')->nullable();
            $table->text('provider_message')->nullable();
            $table->timestamp('consent_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('cac_applications', function (Blueprint $table) {
            $table->timestamp('submission_started_at')->nullable()->after('submitted_at');
            $table->timestamp('workspace_upgraded_at')->nullable()->after('approved_at');
        });

        Schema::table('cac_documents', function (Blueprint $table) {
            $table->timestamp('encrypted_at')->nullable()->after('issued_at');
        });

        Schema::table('cac_provider_events', function (Blueprint $table) {
            $table->string('old_status')->nullable()->after('event_type');
            $table->string('new_status')->nullable()->after('old_status');
            $table->text('query_reasons')->nullable()->after('new_status');
            $table->text('processing_result')->nullable()->after('processing_status');
            $table->timestamp('received_at')->nullable()->after('processed_at');
        });
    }

    public function down(): void
    {
        Schema::table('cac_provider_events', function (Blueprint $table) {
            $table->dropColumn(['old_status', 'new_status', 'query_reasons', 'processing_result', 'received_at']);
        });
        Schema::table('cac_documents', fn (Blueprint $table) => $table->dropColumn('encrypted_at'));
        Schema::table('cac_applications', fn (Blueprint $table) => $table->dropColumn(['submission_started_at', 'workspace_upgraded_at']));
        Schema::dropIfExists('onboarding_cac_lookups');
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'registration_status', 'cac_registration_date', 'cac_registered_address',
                'cac_business_status', 'line_of_business', 'cac_ownership_status',
                'cac_ownership_verified_at', 'unregistered_restrictions', 'cac_upgraded_at',
            ]);
        });
    }
};
