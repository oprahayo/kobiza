<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CacStatusHistory extends Model
{
    protected $table = 'cac_status_history';

    protected $fillable = ['business_id', 'cac_application_id', 'previous_status', 'new_status', 'message', 'source', 'changed_by'];

    public function application(): BelongsTo
    {
        return $this->belongsTo(CacApplication::class, 'cac_application_id');
    }

    public function save(array $options = []): bool
    {
        return $this->exists ? false : parent::save($options);
    }

    public function delete(): ?bool
    {
        return false;
    }
}
