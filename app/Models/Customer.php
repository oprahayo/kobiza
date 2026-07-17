<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Customer extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            $customer->public_token ??= Str::random(40);
        });
    }

    protected $fillable = ['business_id', 'public_token', 'type', 'name', 'company_name', 'email', 'phone', 'whatsapp', 'tax_number', 'cac_registration_number', 'cac_entity_type', 'cac_verified_at', 'currency', 'opening_balance', 'credit_limit', 'notes', 'promotional_email', 'promotional_whatsapp', 'promotional_sms', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2', 'credit_limit' => 'decimal:2', 'cac_verified_at' => 'datetime', 'promotional_email' => 'boolean', 'promotional_whatsapp' => 'boolean', 'promotional_sms' => 'boolean'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function notesHistory(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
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

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_group_memberships')->withTimestamps();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CustomerTag::class, 'customer_tag_assignments')->withTimestamps();
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CustomerCreditTransaction::class);
    }

    public function statementLinks(): HasMany
    {
        return $this->hasMany(CustomerStatementLink::class);
    }

    public function segments(): BelongsToMany
    {
        return $this->belongsToMany(CustomerSegment::class, 'customer_segment_memberships')->withTimestamps();
    }

    public function loyaltyAccounts(): HasMany
    {
        return $this->hasMany(LoyaltyAccount::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(CustomerConsent::class);
    }
}
