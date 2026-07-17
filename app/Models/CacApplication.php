<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CacApplication extends Model
{
    public const STATUSES = ['draft', 'awaiting_payment', 'ready_to_submit', 'submitting', 'submitted', 'under_review', 'conditional_approval', 'needs_correction', 'approved', 'failed', 'cancelled'];

    protected $fillable = ['business_id', 'user_id', 'cac_service_id', 'public_reference', 'provider_reference', 'application_type', 'status', 'current_step', 'proposed_name', 'alternative_name', 'business_activity', 'application_data', 'query_fields', 'query_explanation', 'customer_payment', 'provider_cost', 'service_charge', 'tax_amount', 'refundable_amount', 'non_refundable_amount', 'consent_at', 'paid_at', 'submitted_at', 'submission_started_at', 'approved_at', 'workspace_upgraded_at', 'last_provider_check_at', 'next_reconcile_at', 'reconciliation_attempts'];

    protected function casts(): array
    {
        return ['application_data' => 'encrypted:array', 'query_fields' => 'encrypted:array', 'consent_at' => 'datetime', 'paid_at' => 'datetime', 'submitted_at' => 'datetime', 'submission_started_at' => 'datetime', 'approved_at' => 'datetime', 'workspace_upgraded_at' => 'datetime', 'last_provider_check_at' => 'datetime', 'next_reconcile_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CacService::class, 'cac_service_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(CacApplicationParty::class)->orderBy('position');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CacDocument::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CacTransaction::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(CacStatusHistory::class)->latest('id');
    }

    public function providerEvents(): HasMany
    {
        return $this->hasMany(CacProviderEvent::class);
    }
}
