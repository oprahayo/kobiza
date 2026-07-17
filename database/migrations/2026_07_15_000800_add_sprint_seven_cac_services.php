<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nationality', 80)->nullable()->after('country');
            $table->boolean('is_platform_admin')->default(false)->after('status');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->string('tin', 80)->nullable()->after('cac_number');
            $table->string('registered_name')->nullable()->after('tin');
            $table->string('cac_entity_type', 80)->nullable()->after('registered_name');
            $table->timestamp('cac_verified_at')->nullable()->after('cac_entity_type');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('cac_registration_number', 80)->nullable()->after('tax_number');
            $table->string('cac_entity_type', 80)->nullable()->after('cac_registration_number');
            $table->timestamp('cac_verified_at')->nullable()->after('cac_entity_type');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('tax_number')->nullable();
            $table->string('cac_registration_number', 80)->nullable();
            $table->string('cac_entity_type', 80)->nullable();
            $table->timestamp('cac_verified_at')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'name']);
        });

        Schema::create('cac_services', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('service_type');
            $table->decimal('provider_cost', 14, 2)->default(0);
            $table->decimal('customer_price', 14, 2)->default(0);
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->decimal('refundable_amount', 14, 2)->default(0);
            $table->decimal('non_refundable_amount', 14, 2)->default(0);
            $table->json('permitted_fields')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('cac_provider_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique();
            $table->text('credentials')->nullable();
            $table->json('feature_flags')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('cac_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cac_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_reference', 40)->unique();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('search_type');
            $table->string('query_hash', 64);
            $table->string('status')->default('pending');
            $table->string('registered_name')->nullable();
            $table->string('registration_number', 80)->nullable();
            $table->string('tin', 80)->nullable();
            $table->string('entity_type', 80)->nullable();
            $table->text('verified_details')->nullable();
            $table->text('provider_response')->nullable();
            $table->timestamp('consent_at');
            $table->foreignId('consent_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
            $table->index(['business_id', 'subject_type', 'subject_id']);
        });

        Schema::create('cac_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('cac_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_reference', 40)->unique();
            $table->string('provider_reference')->nullable()->unique();
            $table->string('application_type')->default('business_name');
            $table->string('status')->default('draft');
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->string('proposed_name')->nullable();
            $table->string('alternative_name')->nullable();
            $table->text('business_activity')->nullable();
            $table->text('application_data')->nullable();
            $table->text('query_fields')->nullable();
            $table->text('query_explanation')->nullable();
            $table->decimal('customer_payment', 14, 2)->default(0);
            $table->decimal('provider_cost', 14, 2)->default(0);
            $table->decimal('service_charge', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('refundable_amount', 14, 2)->default(0);
            $table->decimal('non_refundable_amount', 14, 2)->default(0);
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_provider_check_at')->nullable();
            $table->timestamp('next_reconcile_at')->nullable();
            $table->unsignedSmallInteger('reconciliation_attempts')->default(0);
            $table->timestamps();
            $table->index(['business_id', 'status', 'created_at']);
            $table->index(['status', 'next_reconcile_at']);
        });

        Schema::create('cac_application_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cac_application_id')->constrained()->cascadeOnDelete();
            $table->string('party_type')->default('owner');
            $table->text('personal_data');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('cac_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cac_application_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('public_reference', 40)->unique();
            $table->string('document_type');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->string('storage_path');
            $table->string('checksum', 64);
            $table->string('validation_status')->default('valid');
            $table->string('quality_warning')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'document_type']);
        });

        Schema::create('cac_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cac_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cac_application_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cac_verification_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_reference', 40)->unique();
            $table->string('provider_reference')->nullable();
            $table->char('currency', 3)->default('NGN');
            $table->decimal('customer_payment', 14, 2)->default(0);
            $table->decimal('provider_cost', 14, 2)->default(0);
            $table->decimal('service_charge', 14, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('refundable_amount', 14, 2)->default(0);
            $table->decimal('non_refundable_amount', 14, 2)->default(0);
            $table->string('status')->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('cac_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cac_application_id')->constrained()->cascadeOnDelete();
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->text('message')->nullable();
            $table->string('source')->default('kobiza');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'cac_application_id', 'created_at'], 'cac_status_history_lookup');
        });

        Schema::create('cac_provider_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cac_application_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider');
            $table->string('event_reference');
            $table->string('transaction_reference')->nullable();
            $table->string('event_type');
            $table->text('payload');
            $table->string('processing_status')->default('received');
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_reference']);
            $table->index(['processing_status', 'created_at']);
        });

        $permissions = [
            ['use_cac_services', 'Use CAC services', 'cac'],
            ['verify_businesses', 'Verify businesses', 'cac'],
            ['register_business_names', 'Register business names', 'cac'],
            ['manage_cac_documents', 'Manage CAC identity documents', 'cac'],
        ];

        foreach ($permissions as [$code, $name, $group]) {
            $permissionId = DB::table('permissions')->where('code', $code)->value('id')
                ?? DB::table('permissions')->insertGetId(['code' => $code, 'name' => $name, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
            $roleIds = DB::table('roles')->whereIn('code', ['owner', 'administrator'])->pluck('id');
            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }

        $services = [
            ['verify_registration_number', 'Registration-number verification', 'verification', 0, 2500, 0, 0, 2500, json_encode(['registered_name', 'registration_number', 'entity_type', 'status', 'registered_address'])],
            ['verify_business_name', 'Business-name search', 'verification', 0, 2500, 0, 0, 2500, json_encode(['registered_name', 'registration_number', 'entity_type', 'status'])],
            ['verify_tin', 'TIN search', 'verification', 0, 2500, 0, 0, 2500, json_encode(['registered_name', 'registration_number', 'tin', 'entity_type', 'status'])],
            ['premium_validation', 'Premium business validation', 'verification', 0, 5000, 0, 0, 5000, json_encode(['registered_name', 'registration_number', 'tin', 'entity_type', 'status', 'registered_address', 'registration_date'])],
            ['business_name_registration', 'Business-name registration', 'registration', 0, 25000, 0, 5000, 20000, null],
        ];
        foreach ($services as $service) {
            DB::table('cac_services')->insert([
                'code' => $service[0], 'name' => $service[1], 'service_type' => $service[2],
                'provider_cost' => $service[3], 'customer_price' => $service[4], 'tax_rate' => $service[5],
                'refundable_amount' => $service[6], 'non_refundable_amount' => $service[7],
                'permitted_fields' => $service[8], 'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cac_provider_events');
        Schema::dropIfExists('cac_status_history');
        Schema::dropIfExists('cac_transactions');
        Schema::dropIfExists('cac_documents');
        Schema::dropIfExists('cac_application_parties');
        Schema::dropIfExists('cac_applications');
        Schema::dropIfExists('cac_verifications');
        Schema::dropIfExists('cac_provider_settings');
        Schema::dropIfExists('cac_services');
        Schema::dropIfExists('suppliers');

        $permissionIds = DB::table('permissions')->whereIn('code', ['use_cac_services', 'verify_businesses', 'register_business_names', 'manage_cac_documents'])->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['cac_registration_number', 'cac_entity_type', 'cac_verified_at']);
        });
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['tin', 'registered_name', 'cac_entity_type', 'cac_verified_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['nationality', 'is_platform_admin']);
        });
    }
};
