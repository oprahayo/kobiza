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
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('id');
            $table->string('company_name')->nullable()->after('name');
            $table->string('supply_description')->nullable()->after('phone');
            $table->text('address')->nullable()->after('supply_description');
            $table->string('city')->nullable()->after('address');
            $table->string('state')->nullable()->after('city');
            $table->string('country', 2)->nullable()->after('state');
            $table->string('bank_name')->nullable()->after('tax_number');
            $table->string('bank_account_name')->nullable()->after('bank_name');
            $table->string('bank_account_number', 40)->nullable()->after('bank_account_name');
            $table->unsignedInteger('payment_terms_days')->default(0)->after('bank_account_number');
            $table->decimal('balance_cache', 14, 2)->default(0)->after('payment_terms_days');
            $table->decimal('credit_balance', 14, 2)->default(0)->after('balance_cache');
            $table->text('notes')->nullable()->after('credit_balance');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('inventory_type')->default('resale_product')->after('type');
            $table->string('storage_area')->nullable()->after('inventory_type');
            $table->decimal('last_purchase_cost', 14, 2)->nullable()->after('cost_price');
            $table->decimal('weighted_average_cost', 14, 2)->nullable()->after('last_purchase_cost');
            $table->index(['business_id', 'inventory_type']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('last_purchase_cost', 14, 2)->nullable()->after('cost_price');
            $table->decimal('weighted_average_cost', 14, 2)->nullable()->after('last_purchase_cost');
        });

        Schema::table('stock_purchases', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('location_id')->constrained('suppliers')->nullOnDelete();
            $table->string('idempotency_key')->nullable()->after('reference');
            $table->unique(['business_id', 'idempotency_key']);
        });

        Schema::create('purchase_approval_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount_threshold', 14, 2)->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('requester_role')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('inventory_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'is_active']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('purchase_order_number');
            $table->string('idempotency_key');
            $table->char('currency', 3);
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('status')->default('draft');
            $table->string('approval_status')->default('not_required');
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'purchase_order_number']);
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'status', 'expected_delivery_date']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('item_name');
            $table->string('inventory_type')->default('resale_product');
            $table->decimal('ordered_quantity', 14, 3);
            $table->decimal('received_quantity', 14, 3)->default(0);
            $table->decimal('damaged_quantity', 14, 3)->default(0);
            $table->decimal('rejected_quantity', 14, 3)->default(0);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('tax_rate', 7, 4)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
            $table->index(['business_id', 'product_id', 'product_variant_id'], 'po_items_product_variant');
        });

        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('receipt_number');
            $table->string('idempotency_key');
            $table->string('status')->default('completed');
            $table->boolean('excess_confirmed')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
            $table->unique(['business_id', 'receipt_number']);
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'purchase_order_id', 'received_at']);
        });

        Schema::create('stock_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('substitute_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('substitute_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->decimal('ordered_quantity', 14, 3)->default(0);
            $table->decimal('previously_received', 14, 3)->default(0);
            $table->decimal('received_now', 14, 3)->default(0);
            $table->decimal('damaged_quantity', 14, 3)->default(0);
            $table->decimal('rejected_quantity', 14, 3)->default(0);
            $table->decimal('accepted_quantity', 14, 3)->default(0);
            $table->decimal('remaining_quantity', 14, 3)->default(0);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('bill_number');
            $table->string('idempotency_key');
            $table->char('currency', 3);
            $table->decimal('amount', 14, 2);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('balance_total', 14, 2);
            $table->date('bill_date');
            $table->date('due_date')->nullable();
            $table->string('status')->default('unpaid');
            $table->string('attachment_path')->nullable();
            $table->boolean('is_disputed')->default(false);
            $table->text('dispute_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'bill_number']);
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'status', 'due_date']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('payment_reference');
            $table->string('idempotency_key');
            $table->char('currency', 3);
            $table->decimal('amount', 14, 2);
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('unapplied_amount', 14, 2)->default(0);
            $table->string('method');
            $table->string('status')->default('confirmed');
            $table->date('payment_date');
            $table->string('external_reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'payment_reference']);
            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'supplier_id', 'payment_date']);
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_bill_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['supplier_payment_id', 'supplier_bill_id']);
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('return_number');
            $table->string('idempotency_key');
            $table->string('reason');
            $table->string('resolution')->default('supplier_credit');
            $table->decimal('total', 14, 2)->default(0);
            $table->string('status')->default('completed');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('returned_at');
            $table->timestamps();
            $table->unique(['business_id', 'return_number']);
            $table->unique(['business_id', 'idempotency_key']);
        });

        Schema::create('supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::create('supplier_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('transaction_type');
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->decimal('balance_after', 14, 2)->default(0);
            $table->nullableMorphs('reference');
            $table->date('transaction_date');
            $table->string('description');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'supplier_id', 'transaction_date']);
        });

        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('supplier_sku')->nullable();
            $table->decimal('last_cost', 14, 2)->nullable();
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'product_id', 'product_variant_id'], 'supplier_product_variant_unique');
        });

        Schema::create('product_cost_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('previous_cost', 14, 2)->nullable();
            $table->decimal('purchase_cost', 14, 2);
            $table->decimal('weighted_average_cost', 14, 2);
            $table->decimal('change_percent', 9, 2)->default(0);
            $table->boolean('review_selling_price')->default(false);
            $table->nullableMorphs('source');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'product_id', 'created_at']);
        });

        Schema::create('supplier_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('public_token', 40)->unique();
            $table->string('name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('procurement_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('activity_type');
            $table->nullableMorphs('subject');
            $table->string('description');
            $table->json('data')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'supplier_id', 'created_at']);
        });

        $this->seedPermissions();

        DB::table('suppliers')->whereNull('public_token')->orderBy('id')->eachById(function ($supplier) {
            DB::table('suppliers')->where('id', $supplier->id)->update(['public_token' => Str::random(40)]);
        });
    }

    private function seedPermissions(): void
    {
        $definitions = [
            ['manage_suppliers', 'Manage suppliers', 'procurement'],
            ['create_purchase_orders', 'Create purchase orders', 'procurement'],
            ['approve_purchase_orders', 'Approve purchase orders', 'procurement'],
            ['receive_stock', 'Receive purchased stock', 'procurement'],
            ['manage_supplier_bills', 'Manage supplier bills', 'procurement'],
            ['pay_suppliers', 'Pay suppliers', 'procurement'],
            ['return_supplier_stock', 'Return stock to suppliers', 'procurement'],
            ['view_procurement_reports', 'View procurement reports', 'reports'],
        ];

        foreach ($definitions as [$code, $name, $group]) {
            $permissionId = DB::table('permissions')->where('code', $code)->value('id');
            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId(compact('code', 'name', 'group') + ['created_at' => now(), 'updated_at' => now()]);
            }
            $roleCodes = match ($code) {
                'manage_suppliers', 'create_purchase_orders' => ['owner', 'administrator', 'manager', 'inventory_officer'],
                'approve_purchase_orders' => ['owner', 'administrator', 'manager'],
                'receive_stock', 'return_supplier_stock' => ['owner', 'administrator', 'manager', 'inventory_officer'],
                'manage_supplier_bills', 'view_procurement_reports' => ['owner', 'administrator', 'manager', 'accountant'],
                'pay_suppliers' => ['owner', 'administrator', 'accountant'],
                default => ['owner', 'administrator'],
            };
            $roleIds = DB::table('roles')->whereIn('code', $roleCodes)->pluck('id');
            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_activities');
        Schema::dropIfExists('supplier_documents');
        Schema::dropIfExists('supplier_notes');
        Schema::dropIfExists('product_cost_histories');
        Schema::dropIfExists('supplier_products');
        Schema::dropIfExists('supplier_transactions');
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_bills');
        Schema::dropIfExists('stock_receipt_items');
        Schema::dropIfExists('stock_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('purchase_approval_rules');

        Schema::table('stock_purchases', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'idempotency_key']);
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn('idempotency_key');
        });
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn(['last_purchase_cost', 'weighted_average_cost']));
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'inventory_type']);
            $table->dropColumn(['inventory_type', 'storage_area', 'last_purchase_cost', 'weighted_average_cost']);
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'company_name', 'supply_description', 'address', 'city', 'state', 'country', 'bank_name', 'bank_account_name', 'bank_account_number', 'payment_terms_days', 'balance_cache', 'credit_balance', 'notes']);
        });
    }
};
