<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProcurementActivity extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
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
