<?php

namespace App\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;

class EquivalenceSurchargeRates
{
    // Ley 37/1992, art. 161. Tobacco (1.75) is taxed at the general 21% VAT.
    private const RATES_BY_VAT_PERCENT = [
        '21' => [5.2, 1.75],
        '10' => [1.4],
        '4' => [0.5],
    ];

    /** @return float[] */
    public static function allowedFor(Percentage $vat): array
    {
        return [0.0, ...(self::RATES_BY_VAT_PERCENT[(string) round($vat->value, 2)] ?? [])];
    }

    public static function guardAllowedFor(Percentage $surcharge, Percentage $vat): void
    {
        $allowed = self::allowedFor($vat);
        if (!in_array(round($surcharge->value, 2), $allowed)) {
            throw new InvalidArgumentException(
                'equivalence surcharge',
                sprintf('%s does not go with %s VAT, allowed: %s', $surcharge, $vat, implode(', ', $allowed)),
            );
        }
    }
}
