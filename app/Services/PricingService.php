<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class PricingService
{
    public function line(float $quantity, float $unitPrice, float $discount, float $taxRate): array
    {
        $grossCents = (int) round($quantity * $this->cents($unitPrice));
        $discountCents = $this->cents($discount);

        if ($discountCents > $grossCents) {
            throw ValidationException::withMessages(['items' => 'An item discount cannot exceed its line value.']);
        }

        $taxableCents = $grossCents - $discountCents;
        $taxCents = (int) round($taxableCents * ($taxRate / 100));

        return [
            'gross' => $grossCents / 100,
            'discount' => $discountCents / 100,
            'tax' => $taxCents / 100,
            'total' => ($taxableCents + $taxCents) / 100,
        ];
    }

    public function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
