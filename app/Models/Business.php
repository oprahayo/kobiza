<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_user_id', 'name', 'slug', 'business_type', 'category', 'country',
        'currency', 'timezone', 'email', 'phone', 'whatsapp', 'description', 'store_slug', 'public_token',
        'brand_color', 'logo_path', 'cover_path', 'weekly_order_volume',
        'bank_name', 'bank_account_name', 'bank_account_number', 'payment_instructions',
        'staff_count', 'location_count', 'sells_online', 'existing_system',
        'cac_registered', 'registration_status', 'cac_number', 'tin', 'registered_name', 'cac_entity_type', 'cac_verified_at',
        'cac_registration_date', 'cac_registered_address', 'cac_business_status', 'line_of_business',
        'cac_ownership_status', 'cac_ownership_verified_at', 'unregistered_restrictions', 'cac_upgraded_at', 'onboarding_step',
        'onboarding_completed_at', 'status',
    ];

    protected function casts(): array
    {
        return [
            'sells_online' => 'boolean',
            'cac_registered' => 'boolean',
            'cac_verified_at' => 'datetime',
            'cac_registration_date' => 'date',
            'cac_ownership_verified_at' => 'datetime',
            'unregistered_restrictions' => 'array',
            'cac_upgraded_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(BusinessUser::class)
            ->withPivot(['role_id', 'location_id', 'status', 'joined_at'])
            ->withTimestamps();
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function storeSetting(): HasOne
    {
        return $this->hasOne(StoreSetting::class);
    }

    public function shippingRates(): HasMany
    {
        return $this->hasMany(ShippingRate::class)->orderBy('position');
    }

    public function storePages(): HasMany
    {
        return $this->hasMany(StorePage::class)->orderBy('title');
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function customerSegments(): HasMany
    {
        return $this->hasMany(CustomerSegment::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function loyaltyPrograms(): HasMany
    {
        return $this->hasMany(LoyaltyProgram::class);
    }

    public function referralPrograms(): HasMany
    {
        return $this->hasMany(ReferralProgram::class);
    }

    public function marketingEvents(): HasMany
    {
        return $this->hasMany(MarketingEvent::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function marketingAttributions(): HasMany
    {
        return $this->hasMany(MarketingAttribution::class);
    }

    public function merchantNotifications(): HasMany
    {
        return $this->hasMany(MerchantNotification::class);
    }

    public function hospitalityProfile(): HasOne
    {
        return $this->hasOne(HospitalityProfile::class);
    }

    public function venueAreas(): HasMany
    {
        return $this->hasMany(VenueArea::class);
    }

    public function servicePoints(): HasMany
    {
        return $this->hasMany(ServicePoint::class);
    }

    public function preparationStations(): HasMany
    {
        return $this->hasMany(PreparationStation::class);
    }

    public function tableSessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    public function staffOrderAlerts(): HasMany
    {
        return $this->hasMany(StaffOrderAlert::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function expenseCategories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class);
    }

    public function customerGroups(): HasMany
    {
        return $this->hasMany(CustomerGroup::class);
    }

    public function customerTags(): HasMany
    {
        return $this->hasMany(CustomerTag::class);
    }

    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    public function stockPurchases(): HasMany
    {
        return $this->hasMany(StockPurchase::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(BusinessSubscription::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function stockReceipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function supplierBills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function supplierPayments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function supplierReturns(): HasMany
    {
        return $this->hasMany(SupplierReturn::class);
    }

    public function purchaseApprovalRules(): HasMany
    {
        return $this->hasMany(PurchaseApprovalRule::class);
    }

    public function cacVerifications(): HasMany
    {
        return $this->hasMany(CacVerification::class);
    }

    public function cacApplications(): HasMany
    {
        return $this->hasMany(CacApplication::class);
    }

    public function cacTransactions(): HasMany
    {
        return $this->hasMany(CacTransaction::class);
    }

    public function cacDocuments(): HasMany
    {
        return $this->hasMany(CacDocument::class);
    }
}
