<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class SimplifiedInvoiceTest extends TestCase
{
    public function test_is_simplified_and_paid_on_its_date(): void
    {
        $invoice = $this->invoice([new InvoiceLine('Sales', 1, new Money(100_00), new Percentage(21))]);

        $this->assertSame(InvoiceKind::Simplified, $invoice->kind());
        $this->assertEquals(new \DateTime('2026-12-20'), $invoice->paidOn());
    }

    public function test_adds_up_its_lines_per_vat_rate(): void
    {
        $invoice = $this->invoice([
            new InvoiceLine('Drinks', 1, new Money(413_22), new Percentage(21)),
            new InvoiceLine('Food', 1, new Money(181_82), new Percentage(10)),
        ]);

        $this->assertEquals(new Money(595_04), $invoice->baseAmount);
        $this->assertEquals(new Money(86_78 + 18_18), $invoice->vatAmount);
        $this->assertEquals(new Money(700_00), $invoice->totalAmount());
    }

    public function test_no_lines_fails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invoice lines: cannot be empty');

        $this->invoice([]);
    }

    public function test_has_no_equivalence_surcharge(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a simplified invoice has no equivalence surcharge');

        $this->invoice([new InvoiceLine('Sales', 1, new Money(100_00), new Percentage(21), new Percentage(5.2))]);
    }

    private function invoice(array $lines): SimplifiedInvoice
    {
        return new SimplifiedInvoice(
            new Id(9),
            new TaxIdentity(new Id(23), "EMITTER SL", "43186322G", new Address("ONE STREET 123", "07013")),
            new \DateTime('2026-12-20'),
            $lines,
        );
    }
}
