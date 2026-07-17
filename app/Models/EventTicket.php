<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventTicket extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_checked_in_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(MarketingEvent::class, 'marketing_event_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(EventReservation::class, 'event_reservation_id');
    }

    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(EventTicketType::class, 'event_ticket_type_id');
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(EventCheckin::class);
    }
}
