<?php

namespace App\Services;

use App\Models\Business;
use App\Models\DocumentSequence;

class DocumentNumberService
{
    public function next(Business $business, string $type, string $prefix): string
    {
        $sequence = DocumentSequence::firstOrCreate(
            ['business_id' => $business->getKey(), 'type' => $type],
            ['next_value' => 1],
        );
        $sequence = DocumentSequence::whereKey($sequence->getKey())->lockForUpdate()->firstOrFail();
        $number = $sequence->next_value;
        $sequence->increment('next_value');

        return $prefix.'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
