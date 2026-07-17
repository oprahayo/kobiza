<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacProviderEvent extends Model
{
    protected $fillable = ['cac_application_id', 'provider', 'event_reference', 'transaction_reference', 'event_type', 'old_status', 'new_status', 'query_reasons', 'payload', 'processing_status', 'processing_result', 'error_message', 'processed_at', 'received_at'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'query_reasons' => 'encrypted:array', 'processing_result' => 'encrypted', 'processed_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(CacApplication::class, 'cac_application_id');
    }
}
