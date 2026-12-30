<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class FullInvoiceTest extends TestCase
{
    public function test_is_full(): void
    {
        $this->assertSame(InvoiceKind::Full, $this->invoice()->kind());
    }

    public function test_no_lines_fails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invoice lines: cannot be empty');

        $this->invoice(lines: []);
    }

    public function test_wrong_class_lines_fails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invoice lines: is not an InvoiceLine instance');

        $this->invoice(lines: [new \stdClass()]);
    }

    public function test_base_amount_from_lines(): void
    {
        $invoice = $this->invoice(lines: [new InvoiceLine("Capsa 12 Moixa Amber Ale", 2, new Money(2200), new Percentage(21))]);

        $this->assertEquals(new Money(4400), $invoice->baseAmount);
    }

    public function test_vat_amount_from_lines(): void
    {
        $invoice = $this->invoice(lines: [
            new InvoiceLine("Capsa 12 Moixa Feresta", 1, new Money(2800), new Percentage(21)),
            new InvoiceLine("Capsa 12 Moixa Amber Ale", 1, new Money(2200), new Percentage(21)),
        ]);

        $this->assertEquals(new Money(1050), $invoice->vatAmount);
    }

    public function test_total_amount_from_lines(): void
    {
        $invoice = $this->invoice(lines: [new InvoiceLine("Capsa 12 Moixa Feresta", 2, new Money(2800), new Percentage(21))]);

        $this->assertEquals(new Money(6776), $invoice->totalAmount());
    }

    public function test_equivalence_surcharge_amount_from_lines_is_in_the_total(): void
    {
        $invoice = $this->invoice(lines: [
            new InvoiceLine("Capsa 12 Moixa Feresta", 2, new Money(2800), new Percentage(21), new Percentage(5.2)),
            new InvoiceLine("Olives", 1, new Money(1000), new Percentage(10), new Percentage(1.4)),
        ]);

        $this->assertEquals(new Money(291 + 14), $invoice->equivalenceSurchargeAmount);
        $this->assertEquals(new Money(6600 + 1276 + 305), $invoice->totalAmount());
    }

    public function test_is_unpaid_by_default(): void
    {
        $this->assertNull($this->invoice()->paidOn());
    }

    public function test_can_be_created_paid(): void
    {
        $this->assertEquals(new \DateTime('2026-12-01'), $this->invoice(new \DateTime('2026-12-01'))->paidOn());
    }

    public function test_cannot_be_created_paid_before_its_date(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('paid_on: cannot be before the invoice date');

        $this->invoice(new \DateTime('2026-11-27'));
    }

    public function test_can_be_marked_paid_on_its_own_date_or_later(): void
    {
        $onItsDate = $this->invoice();
        $onItsDate->markPaidOn(new \DateTime('2026-11-28'));
        $later = $this->invoice();
        $later->markPaidOn(new \DateTime('2026-12-01'));

        $this->assertEquals(new \DateTime('2026-11-28'), $onItsDate->paidOn());
        $this->assertEquals(new \DateTime('2026-12-01'), $later->paidOn());
    }

    public function test_paid_on_its_day_at_an_earlier_hour_counts_as_its_date(): void
    {
        $invoice = $this->invoice(date: new \DateTime('2026-11-28 18:00'));

        $invoice->markPaidOn(new \DateTime('2026-11-28 09:00'));

        $this->assertEquals(new \DateTime('2026-11-28 09:00'), $invoice->paidOn());
    }

    public function test_cannot_be_marked_paid_before_its_date(): void
    {
        $invoice = $this->invoice();

        try {
            $invoice->markPaidOn(new \DateTime('2026-11-27'));
            $this->fail('No exception thrown');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('paid_on: cannot be before the invoice date', $exception->getMessage());
        }
        $this->assertNull($invoice->paidOn());
    }

    public function test_can_be_marked_unpaid(): void
    {
        $invoice = $this->invoice(new \DateTime('2026-12-01'));

        $invoice->markUnpaid();

        $this->assertNull($invoice->paidOn());
    }

    private function invoice(
        ?\DateTime $paidOn = null,
        ?array $lines = null,
        \DateTime $date = new \DateTime('2026-11-28'),
    ): FullInvoice {
        return new FullInvoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new TaxIdentity(new Id(23), "EMITTER SL", "43186322G", new Address("ONE STREET 123", "07013")),
            new TaxIdentity(new Id(44), "RECEIVER SL", "B072556616", new Address("OTHER STREET 321", "07001")),
            $date,
            $lines ?? [new InvoiceLine("Capsa 6 Moixa Feresta", 1, new Money(1600), new Percentage(21))],
            $paidOn,
        );
    }
}
