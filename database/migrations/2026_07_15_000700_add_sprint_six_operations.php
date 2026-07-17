<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 7)->default('#FE6207');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->char('currency', 3);
            $table->string('payment_method');
            $table->date('expense_date');
            $table->string('receipt_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'expense_date']);
            $table->index(['business_id', 'location_id', 'expense_date']);
        });

        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('color', 7)->default('#FE851D');
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('customer_group_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'customer_group_id']);
            $table->index(['business_id', 'customer_group_id']);
        });

        Schema::create('customer_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 7)->default('#040B26');
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('customer_tag_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_tag_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'customer_tag_id']);
            $table->index(['business_id', 'customer_tag_id']);
        });

        Schema::create('customer_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('reference');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'reference']);
            $table->index(['business_id', 'customer_id', 'created_at']);
        });

        Schema::create('customer_statement_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 64)->unique();
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('last_accessed_at')->nullable();
            $table->unsignedInteger('access_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'customer_id', 'expires_at']);
        });

        Schema::create('invoice_reminder_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('timing');
            $table->integer('offset_days')->default(0);
            $table->string('channel')->default('email');
            $table->timestamp('scheduled_for');
            $table->string('status')->default('scheduled');
            $table->timestamp('last_sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'status', 'scheduled_for']);
        });

        Schema::create('invoice_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_reminder_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel');
            $table->string('recipient')->nullable();
            $table->string('status');
            $table->text('message');
            $table->text('error_message')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'invoice_id', 'created_at']);
        });

        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('status')->default('open');
            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('expected_closing_cash', 14, 2)->default(0);
            $table->decimal('actual_closing_cash', 14, 2)->nullable();
            $table->decimal('cash_difference', 14, 2)->nullable();
            $table->json('payment_breakdown')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('approval_required')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'location_id', 'status']);
            $table->index(['business_id', 'user_id', 'opened_at']);
        });

        Schema::create('stock_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('supplier')->nullable();
            $table->string('reference');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->char('currency', 3);
            $table->date('purchased_at');
            $table->string('attachment_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'reference']);
        });

        Schema::create('stock_purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::table('inventory_balances', function (Blueprint $table) {
            $table->decimal('target_stock', 14, 3)->nullable()->after('low_stock_threshold');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('email_enabled')->default(true);
            $table->boolean('pwa_enabled')->default(false);
            $table->boolean('sound_enabled')->default(true);
            $table->json('event_preferences')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });

        Schema::table('merchant_notifications', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('business_id')->constrained()->cascadeOnDelete();
            $table->string('priority')->default('normal')->after('type');
            $table->string('action_url')->nullable()->after('message');
            $table->index(['business_id', 'user_id', 'read_at']);
        });

        $this->seedPermissions();
        DB::table('businesses')->get(['id'])->each(function ($business) {
            foreach (['Stock purchase', 'Transport', 'Utilities', 'Rent', 'Marketing', 'Salaries', 'Software', 'General'] as $name) {
                DB::table('expense_categories')->insertOrIgnore(['business_id' => $business->id, 'name' => $name, 'color' => '#FE6207', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    private function seedPermissions(): void
    {
        $definitions = [
            ['view_finance', 'View finance overview', 'finance'],
            ['view_customer_statements', 'View customer statements', 'customers'],
            ['manage_customer_credit', 'Manage customer credit', 'finance'],
            ['manage_reminders', 'Manage invoice reminders', 'sales'],
            ['view_staff_reports', 'View staff performance', 'reports'],
            ['manage_notifications', 'Manage notification preferences', 'operations'],
        ];

        foreach ($definitions as [$code, $name, $group]) {
            DB::table('permissions')->updateOrInsert(['code' => $code], [
                'name' => $name, 'group' => $group, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $permissionId = DB::table('permissions')->where('code', $code)->value('id');

            $roleCodes = match ($code) {
                'view_staff_reports' => ['owner', 'administrator', 'manager'],
                'manage_customer_credit' => ['owner', 'administrator', 'accountant'],
                'manage_reminders' => ['owner', 'administrator', 'manager', 'accountant', 'sales_officer'],
                'manage_notifications' => ['owner', 'administrator', 'manager'],
                default => ['owner', 'administrator', 'manager', 'accountant'],
            };

            DB::table('roles')->whereIn('code', $roleCodes)->get(['id'])->each(function ($role) use ($permissionId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $permissionId]);
            });
        }
    }

    public function down(): void
    {
        $codes = ['view_finance', 'view_customer_statements', 'manage_customer_credit', 'manage_reminders', 'view_staff_reports', 'manage_notifications'];
        $permissionIds = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        Schema::table('merchant_notifications', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'user_id', 'read_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['priority', 'action_url']);
        });
        Schema::dropIfExists('notification_preferences');
        Schema::table('inventory_balances', fn (Blueprint $table) => $table->dropColumn('target_stock'));
        Schema::dropIfExists('stock_purchase_items');
        Schema::dropIfExists('stock_purchases');
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('invoice_reminder_logs');
        Schema::dropIfExists('invoice_reminder_schedules');
        Schema::dropIfExists('customer_statement_links');
        Schema::dropIfExists('customer_credit_transactions');
        Schema::dropIfExists('customer_tag_assignments');
        Schema::dropIfExists('customer_tags');
        Schema::dropIfExists('customer_group_memberships');
        Schema::dropIfExists('customer_groups');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
