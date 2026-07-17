<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingCacLookup extends Model
{
    protected $fillable = [
        'user_id', 'confirmed_business_id', 'public_reference', 'entity_type', 'query_hash',
        'provider', 'provider_mode', 'status', 'verified_details', 'provider_message',
        'consent_at', 'confirmed_at', 'expires_at',
    ];

    protected $hidden = ['query_hash'];

    protected function casts(): array
    {
        return [
            'verified_details' => 'encrypted:array',
            'provider_message' => 'encrypted',
            'consent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBusiness(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'confirmed_business_id');
    }
}
