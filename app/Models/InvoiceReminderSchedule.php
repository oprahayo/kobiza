<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceReminderSchedule extends Model
{
    protected $fillable = ['business_id', 'invoice_id', 'timing', 'offset_days', 'channel', 'scheduled_for', 'status', 'last_sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'datetime', 'last_sent_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
