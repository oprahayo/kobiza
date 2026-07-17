<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacTransaction extends Model
{
    protected $fillable = ['business_id', 'cac_service_id', 'cac_application_id', 'cac_verification_id', 'payment_id', 'public_reference', 'provider_reference', 'currency', 'customer_payment', 'provider_cost', 'service_charge', 'tax_amount', 'refundable_amount', 'non_refundable_amount', 'status', 'created_by'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CacService::class, 'cac_service_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(CacApplication::class, 'cac_application_id');
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(CacVerification::class, 'cac_verification_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
