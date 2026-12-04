<?php

namespace Test\Unit\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\EquivalenceSurchargeRates;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class EquivalenceSurchargeRatesTest extends TestCase
{
    /** @dataProvider allowedRates */
    public function test_allowed_rates_follow_the_vat(float $vat, array $expected): void
    {
        $this->assertSame($expected, EquivalenceSurchargeRates::allowedFor(new Percentage($vat)));
    }

    public static function allowedRates(): array
    {
        return [
            'general, or tobacco' => [21, [0.0, 5.2, 1.75]],
            'reduced' => [10, [0.0, 1.4]],
            'super reduced' => [4, [0.0, 0.5]],
            'exempt' => [0, [0.0]],
            'not a Spanish rate' => [20, [0.0]],
        ];
    }

    /** @dataProvider matchingPairs */
    public function test_accepts_a_rate_matching_the_vat(float $surcharge, float $vat): void
    {
        EquivalenceSurchargeRates::guardAllowedFor(new Percentage($surcharge), new Percentage($vat));

        $this->addToAssertionCount(1);
    }

    public static function matchingPairs(): array
    {
        return [
            [5.2, 21], [1.75, 21], [1.4, 10], [0.5, 4], [0, 21], [0, 10.5],
        ];
    }

    public function test_rejects_a_rate_not_matching_the_vat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('equivalence surcharge: 5.20 % does not go with 10.00 % VAT, allowed: 0, 1.4');

        EquivalenceSurchargeRates::guardAllowedFor(new Percentage(5.2), new Percentage(10));
    }

    public function test_rejects_a_rate_the_law_does_not_have(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EquivalenceSurchargeRates::guardAllowedFor(new Percentage(0.62), new Percentage(21));
    }
}
