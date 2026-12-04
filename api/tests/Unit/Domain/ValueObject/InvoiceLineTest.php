<?php

namespace Test\Unit\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class InvoiceLineTest extends TestCase
{
    public function test_calculates_base_amount(): void
    {
        $invoiceLine = new InvoiceLine(
            "whatever",
            2,
            new Money(1000),
            new Percentage(21.00)
        );
        
        $baseAmount = $invoiceLine->baseAmount();
        
        self::assertInstanceOf(Money::class, $baseAmount);
        self::assertEquals(2000, $baseAmount->amountCents);
    }
    
    public function test_calculates_vat_amount(): void
    {
        $invoiceLine = new InvoiceLine(
            "product",
            2,
            new Money(1000),
            new Percentage(21.00),
        );
        
        $vat = $invoiceLine->vatAmount();
        
        self::assertInstanceOf(Money::class, $vat);
        self::assertEquals(420, $vat->amountCents);
    }
    
    public function test_calculates_line_total_amount(): void
    {
        $invoiceLine = new InvoiceLine(
            "product",
            2,
            new Money(1000),
            new Percentage(21.00),
        );
        
        $totalAmount = $invoiceLine->totalAmount();
        
        self::assertInstanceOf(Money::class, $totalAmount);
        self::assertEquals(2420, $totalAmount->amountCents);
    }

    public function test_rounds_vat_amount_to_cents(): void
    {
        // 3 x 12.50 at 21% is 7.875 VAT
        $invoiceLine = new InvoiceLine("product", 3, new Money(1250), new Percentage(21.00));

        self::assertEquals(788, $invoiceLine->vatAmount()->amountCents);
        self::assertEquals(4538, $invoiceLine->totalAmount()->amountCents);
    }

    public function test_has_no_equivalence_surcharge_by_default(): void
    {
        $invoiceLine = new InvoiceLine("product", 2, new Money(1000), new Percentage(21));

        self::assertEquals(0, $invoiceLine->equivalence_surcharge_percentage->value);
        self::assertEquals(0, $invoiceLine->equivalenceSurchargeAmount()->amountCents);
    }

    public function test_total_includes_equivalence_surcharge_rounded_to_cents(): void
    {
        // 3 x 12.50 at 5.2% is 1.95 surcharge, at 21% 7.875 VAT
        $invoiceLine = new InvoiceLine("product", 3, new Money(1250), new Percentage(21), new Percentage(5.2));

        self::assertEquals(195, $invoiceLine->equivalenceSurchargeAmount()->amountCents);
        self::assertEquals(3750 + 788 + 195, $invoiceLine->totalAmount()->amountCents);
    }

    public function test_rounds_equivalence_surcharge_to_cents(): void
    {
        // 9.99 at 1.4% is 0.13986
        $invoiceLine = new InvoiceLine("product", 1, new Money(999), new Percentage(10), new Percentage(1.4));

        self::assertEquals(14, $invoiceLine->equivalenceSurchargeAmount()->amountCents);
    }

    public function test_rejects_equivalence_surcharge_not_matching_its_vat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InvoiceLine("product", 1, new Money(1000), new Percentage(10), new Percentage(5.2));
    }
}
