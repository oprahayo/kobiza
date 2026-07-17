<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashierShift extends Model
{
    protected $fillable = ['business_id', 'location_id', 'user_id', 'public_token', 'status', 'opening_cash', 'expected_closing_cash', 'actual_closing_cash', 'cash_difference', 'payment_breakdown', 'notes', 'approval_required', 'approved_by', 'approved_at', 'opened_at', 'closed_at'];

    protected function casts(): array
    {
        return ['payment_breakdown' => 'array', 'approval_required' => 'boolean', 'approved_at' => 'datetime', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
