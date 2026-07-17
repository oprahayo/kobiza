<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacDocument extends Model
{
    protected $fillable = ['business_id', 'cac_application_id', 'public_reference', 'document_type', 'original_name', 'mime_type', 'size', 'storage_path', 'checksum', 'validation_status', 'quality_warning', 'uploaded_by', 'issued_at', 'encrypted_at'];

    protected $hidden = ['storage_path', 'checksum'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'encrypted_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(CacApplication::class, 'cac_application_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
