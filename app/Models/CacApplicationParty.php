<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacApplicationParty extends Model
{
    protected $fillable = ['cac_application_id', 'party_type', 'personal_data', 'position'];

    protected function casts(): array
    {
        return ['personal_data' => 'encrypted:array'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(CacApplication::class, 'cac_application_id');
    }
}
