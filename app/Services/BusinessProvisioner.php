<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BusinessProvisioner
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function create(User $owner, array $attributes): Business
    {
        return DB::transaction(function () use ($owner, $attributes) {
            $business = Business::create([
                ...$attributes,
                'owner_user_id' => $owner->getKey(),
                'slug' => $this->uniqueSlug($attributes['name']),
                'public_token' => Str::random(40),
                'onboarding_step' => 'location',
            ]);

            $permissions = $this->permissions();
            $roles = $this->roles($business, $permissions);

            $business->users()->attach($owner->getKey(), [
                'role_id' => $roles['owner']->getKey(),
                'status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $owner->forceFill(['current_business_id' => $business->getKey()])->save();

            foreach (['Stock purchase', 'Transport', 'Utilities', 'Rent', 'Marketing', 'Salaries', 'Software', 'General'] as $category) {
                $business->expenseCategories()->create(['name' => $category, 'color' => '#FE6207', 'status' => 'active']);
            }
            $business->subscription()->create(['plan_name' => 'Trial', 'status' => 'trial', 'trial_ends_at' => now()->addDays(14)]);

            $this->auditLogger->log(
                'business.created',
                $business,
                $owner,
                $business,
                newValues: ['name' => $business->name, 'country' => $business->country],
            );

            return $business;
        });
    }

    public function ensureCommerceDefaults(Business $business, User $owner, array $details = []): Business
    {
        return DB::transaction(function () use ($business, $owner, $details) {
            if (! $business->store_slug) {
                $business->update(['store_slug' => $this->uniqueStoreSlug($business->registered_name ?: $business->name)]);
            }

            $location = $business->locations()->firstOrCreate(
                ['name' => 'Main location'],
                [
                    'type' => 'shop',
                    'address' => $details['registered_address'] ?? null,
                    'city' => $details['city'] ?? null,
                    'state' => $details['state'] ?? null,
                    'country' => $business->country,
                    'phone' => $business->phone,
                    'allows_pickup' => true,
                    'is_shipping_origin' => true,
                    'is_default_pos' => true,
                    'status' => 'active',
                ],
            );

            $business->storeSetting()->firstOrCreate(
                ['business_id' => $business->getKey()],
                [
                    'name' => $business->registered_name ?: $business->name,
                    'status' => 'published',
                    'theme' => 'essential',
                    'brand_color' => $business->brand_color ?: '#FE6207',
                    'whatsapp' => $business->whatsapp,
                    'address' => $details['registered_address'] ?? $location->address,
                    'online_only' => false,
                    'delivery_enabled' => false,
                    'pickup_enabled' => true,
                    'paystack_enabled' => true,
                    'bank_transfer_enabled' => true,
                    'pay_at_pickup_enabled' => false,
                    'cash_on_delivery_enabled' => false,
                    'reservation_minutes' => 30,
                    'homepage_sections' => ['search', 'categories', 'catalogue', 'store_info'],
                    'policies' => [
                        'delivery' => 'Delivery timing and charges are confirmed at checkout.',
                        'returns' => 'Contact the merchant before returning an item.',
                        'privacy' => 'Customer details are used only to process and fulfil orders.',
                        'terms' => 'Orders are subject to product availability and payment confirmation.',
                    ],
                ],
            );

            foreach ([
                'privacy' => ['Privacy Policy', 'Customer details are used only to process and fulfil orders.'],
                'returns' => ['Refund Policy', 'Contact the merchant before returning an item.'],
                'delivery' => ['Delivery Policy', 'Delivery timing and charges are confirmed at checkout.'],
                'terms' => ['Terms and Conditions', 'Orders are subject to product availability and payment confirmation.'],
            ] as $slug => [$title, $content]) {
                $business->storePages()->firstOrCreate(['slug' => $slug], ['title' => $title, 'content' => $content, 'status' => 'published']);
            }

            DB::table('business_user')
                ->where('business_id', $business->getKey())
                ->where('user_id', $owner->getKey())
                ->update(['location_id' => $location->getKey(), 'updated_at' => now()]);

            return $business->fresh(['locations', 'storeSetting']);
        });
    }

    private function permissions()
    {
        $definitions = [
            ['view_dashboard', 'View dashboard', 'dashboard'],
            ['view_revenue', 'View revenue', 'dashboard'],
            ['manage_products', 'Manage products', 'catalogue'],
            ['adjust_inventory', 'Adjust inventory', 'catalogue'],
            ['manage_customers', 'Manage customers', 'customers'],
            ['create_orders', 'Create orders', 'sales'],
            ['cancel_orders', 'Cancel orders', 'sales'],
            ['create_invoices', 'Create invoices', 'sales'],
            ['record_payments', 'Record payments', 'finance'],
            ['issue_refunds', 'Issue refunds', 'finance'],
            ['view_expenses', 'View expenses', 'finance'],
            ['manage_expenses', 'Manage expenses', 'finance'],
            ['view_reports', 'View reports', 'reports'],
            ['view_finance', 'View finance overview', 'finance'],
            ['view_customer_statements', 'View customer statements', 'customers'],
            ['manage_customer_credit', 'Manage customer credit', 'finance'],
            ['manage_reminders', 'Manage invoice reminders', 'sales'],
            ['view_staff_reports', 'View staff performance', 'reports'],
            ['manage_notifications', 'Manage notification preferences', 'operations'],
            ['use_cac_services', 'Use CAC services', 'cac'],
            ['verify_businesses', 'Verify businesses', 'cac'],
            ['register_business_names', 'Register business names', 'cac'],
            ['manage_cac_documents', 'Manage CAC identity documents', 'cac'],
            ['use_pos', 'Use POS', 'pos'],
            ['manage_shifts', 'Manage cashier shifts', 'pos'],
            ['manage_staff', 'Manage staff', 'operations'],
            ['manage_locations', 'Manage locations', 'operations'],
            ['manage_settings', 'Manage settings', 'settings'],
            ['manage_suppliers', 'Manage suppliers', 'procurement'],
            ['create_purchase_orders', 'Create purchase orders', 'procurement'],
            ['approve_purchase_orders', 'Approve purchase orders', 'procurement'],
            ['receive_stock', 'Receive purchased stock', 'procurement'],
            ['manage_supplier_bills', 'Manage supplier bills', 'procurement'],
            ['pay_suppliers', 'Pay suppliers', 'procurement'],
            ['return_supplier_stock', 'Return stock to suppliers', 'procurement'],
            ['view_procurement_reports', 'View procurement reports', 'reports'],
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

        return collect($definitions)->mapWithKeys(function (array $definition) {
            [$code, $name, $group] = $definition;
            $permission = Permission::firstOrCreate(['code' => $code], compact('name', 'group'));

            return [$code => $permission];
        });
    }

    private function roles(Business $business, $permissions): array
    {
        $definitions = [
            'owner' => ['Business Owner', $permissions->keys()->all()],
            'administrator' => ['Administrator', $permissions->keys()->reject(fn ($code) => $code === 'issue_refunds')->all()],
            'manager' => ['Manager', ['view_dashboard', 'view_revenue', 'manage_products', 'adjust_inventory', 'manage_customers', 'create_orders', 'cancel_orders', 'create_invoices', 'record_payments', 'view_expenses', 'view_reports', 'view_finance', 'view_customer_statements', 'manage_reminders', 'view_staff_reports', 'manage_notifications', 'use_cac_services', 'verify_businesses', 'use_pos', 'manage_shifts', 'manage_suppliers', 'create_purchase_orders', 'approve_purchase_orders', 'receive_stock', 'manage_supplier_bills', 'return_supplier_stock', 'view_procurement_reports', 'view_marketing_reports', 'manage_promotions', 'manage_coupons', 'manage_campaigns', 'export_customers', 'manage_loyalty', 'manage_referrals', 'manage_reviews', 'manage_events']],
            'accountant' => ['Accountant', ['view_dashboard', 'view_revenue', 'create_invoices', 'record_payments', 'issue_refunds', 'view_expenses', 'manage_expenses', 'view_reports', 'view_finance', 'view_customer_statements', 'manage_customer_credit', 'manage_reminders', 'manage_supplier_bills', 'pay_suppliers', 'view_procurement_reports', 'view_marketing_reports']],
            'cashier' => ['Cashier', ['view_dashboard', 'manage_customers', 'create_orders', 'record_payments', 'use_pos', 'manage_shifts']],
            'inventory_officer' => ['Inventory Officer', ['view_dashboard', 'manage_products', 'adjust_inventory', 'manage_suppliers', 'create_purchase_orders', 'receive_stock', 'return_supplier_stock']],
            'sales_officer' => ['Sales Officer', ['view_dashboard', 'manage_customers', 'create_orders', 'create_invoices', 'use_cac_services', 'verify_businesses', 'use_pos', 'manage_reviews', 'manage_events']],
            'viewer' => ['Viewer', ['view_dashboard']],
        ];

        $roles = [];

        foreach ($definitions as $code => [$name, $permissionCodes]) {
            $role = Role::create([
                'business_id' => $business->getKey(),
                'name' => $name,
                'code' => $code,
                'is_system' => true,
            ]);
            $role->permissions()->sync($permissions->only($permissionCodes)->pluck('id')->all());
            $roles[$code] = $role;
        }

        return $roles;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'business';
        $slug = $base;
        $suffix = 2;

        while (Business::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function uniqueStoreSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'store';
        $slug = $base;
        $suffix = 2;

        while (Business::where('store_slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
