<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Invoice;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;

class InvoiceTest extends TestCase
{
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
        $invoice = new Invoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new Id(1),
            new Id(2),
            new \DateTime('2026-11-28 18:00'),
        );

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

    public function test_is_full_by_default(): void
    {
        $this->assertSame(InvoiceKind::Full, $this->invoice()->kind);
    }

    public function test_a_simplified_invoice_has_no_number_nor_customer_and_is_paid_on_its_date(): void
    {
        $invoice = Invoice::simplified(new Id(9), new Id(1), new \DateTime('2026-12-20'));

        $this->assertSame(InvoiceKind::Simplified, $invoice->kind);
        $this->assertNull($invoice->invoiceNumber);
        $this->assertNull($invoice->receiverTaxIdentityId);
        $this->assertEquals(new \DateTime('2026-12-20'), $invoice->paidOn());
    }

    public function test_a_simplified_invoice_cannot_have_a_number(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('kind: a simplified invoice has no number and no customer');

        new Invoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new Id(1),
            null,
            new \DateTime('2026-12-20'),
            kind: InvoiceKind::Simplified,
        );
    }

    public function test_a_full_invoice_needs_a_number_and_a_customer(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('kind: a full invoice needs a number and a customer');

        new Invoice(new Id(9), new InvoiceNumber('2026-00001'), new Id(1), null, new \DateTime('2026-12-20'));
    }

    private function invoice(?\DateTime $paidOn = null): Invoice
    {
        return new Invoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new Id(1),
            new Id(2),
            new \DateTime('2026-11-28'),
            $paidOn,
        );
    }
}
