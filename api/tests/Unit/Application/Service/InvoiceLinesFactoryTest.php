<?php

namespace Test\Unit\Application\Service;

use App\Application\Service\InvoiceLinesFactory;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class InvoiceLinesFactoryTest extends TestCase
{
    public function test_builds_the_lines_in_order_without_surcharge_by_default(): void
    {
        $lines = InvoiceLinesFactory::fromArrays([
            ['concept' => "Malt", 'quantity' => 2, 'amount' => 100_00, 'vat_percent' => 10],
            [
                'concept' => "Beer",
                'quantity' => 1,
                'amount' => 50_00,
                'vat_percent' => 21,
                'equivalence_surcharge_percent' => 5.2,
            ],
        ]);

        $this->assertEquals([
            new InvoiceLine("Malt", 2, new Money(100_00), new Percentage(10)),
            new InvoiceLine("Beer", 1, new Money(50_00), new Percentage(21), new Percentage(5.2)),
        ], $lines);
    }
}
