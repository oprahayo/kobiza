<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacVerification extends Model
{
    protected $fillable = ['business_id', 'cac_service_id', 'public_reference', 'subject_type', 'subject_id', 'search_type', 'query_hash', 'status', 'registered_name', 'registration_number', 'tin', 'entity_type', 'verified_details', 'provider_response', 'consent_at', 'consent_user_id', 'verified_at'];

    protected $hidden = ['provider_response', 'query_hash'];

    protected function casts(): array
    {
        return ['verified_details' => 'encrypted:array', 'provider_response' => 'encrypted:array', 'consent_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CacService::class, 'cac_service_id');
    }

    public function consentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_user_id');
    }
}
