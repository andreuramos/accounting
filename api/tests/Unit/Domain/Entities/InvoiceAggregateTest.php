<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;

class InvoiceAggregateTest extends TestCase
{
    const INVOICE_ID = 1256;
    const INVOICE_NUMBER = "whatever01";

    public function setUp(): void
    {
        $this->invoice = new Invoice(
            new Id(self::INVOICE_ID),
            new InvoiceNumber(self::INVOICE_NUMBER),
            new Id(23),
            new Id(44),
            new \DateTime()
        );
        $this->emitterTaxIdentity = new TaxIdentity(
            new Id(23),
            "EMITTER",
            "EMITTER SL",
            "43186322G",
            new Address("ONE STREET 123", "07013"),
        );
        $this->receiverTaxIdentity = new TaxIdentity(
            new Id(44),
            "RECEIVER",
            "RECEIVER SL",
            "B072556616",
            new Address("OTHER STREET 321", "07001"),
        );
    }

    public function test_no_lines_fails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceAggregate($this->invoice, [], $this->emitterTaxIdentity, $this->receiverTaxIdentity);
    }

    public function test_wrong_class_lines_fails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceAggregate($this->invoice, [new \stdClass()], $this->emitterTaxIdentity, $this->receiverTaxIdentity);
    }

    public function test_proxies_invoice_entity_id(): void
    {
        $invoiceLine = new InvoiceLine(
            "Capsa 6 Moixa Feresta",
            1,
            new Money(1600),
            new Percentage(21),
        );
        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$invoiceLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity
        );

        self::assertEquals(self::INVOICE_ID, $aggregate->id()->getInt());
    }

    public function test_proxies_invoice_number(): void
    {
        $invoiceLine = new InvoiceLine(
            "Capsa 6 Moixa Feresta",
            1,
            new Money(1600),
            new Percentage(21),
        );
        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$invoiceLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity
        );

        self::assertEquals(self::INVOICE_NUMBER, $aggregate->invoiceNumber());
    }

    public function test_base_amount_from_lines(): void
    {
        $invoiceLine = new InvoiceLine(
            "Capsa 12 Moixa Amber Ale",
            2,
            new Money(2200),
            new Percentage(21),
        );

        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$invoiceLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity,
        );

        self::assertEquals(4400, $aggregate->baseAmount()->amountCents);
    }
    
    public function test_vat_amount_from_lines(): void
    {
        $invoiceLine = new InvoiceLine(
            "Capsa 12 Moixa Feresta",
            1,
            new Money(2800),
            new Percentage(21),
        );
        $otherLine = new InvoiceLine(
            "Capsa 12 Moixa Amber Ale",
            1,
            new Money(2200),
            new Percentage(21),
        );
        
        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$invoiceLine, $otherLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity,
        );
        
        $this->assertEquals(new Money(1050), $aggregate->vatAmount());
    }
    
    public function test_total_amount_from_lines(): void
    {
        $invoiceLine = new InvoiceLine(
            "Capsa 12 Moixa Feresta",
            2,
            new Money(2800),
            new Percentage(21),
        );
        
        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$invoiceLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity,
        );
        
        $this->assertEquals(new Money(6776), $aggregate->totalAmount());
    }

    public function test_equivalence_surcharge_amount_from_lines_is_in_the_total(): void
    {
        $retailLine = new InvoiceLine("Capsa 12 Moixa Feresta", 2, new Money(2800), new Percentage(21), new Percentage(5.2));
        $foodLine = new InvoiceLine("Olives", 1, new Money(1000), new Percentage(10), new Percentage(1.4));

        $aggregate = new InvoiceAggregate(
            $this->invoice,
            [$retailLine, $foodLine],
            $this->emitterTaxIdentity,
            $this->receiverTaxIdentity,
        );

        $this->assertEquals(new Money(291 + 14), $aggregate->equivalenceSurchargeAmount());
        $this->assertEquals(new Money(6600 + 1276 + 305), $aggregate->totalAmount());
    }

    public function test_marks_its_invoice_paid_and_unpaid(): void
    {
        $line = new InvoiceLine("Capsa 6 Moixa Feresta", 1, new Money(1600), new Percentage(21));
        $aggregate = new InvoiceAggregate($this->invoice, [$line], $this->emitterTaxIdentity, $this->receiverTaxIdentity);
        $tomorrow = new \DateTime('+1 day');

        $aggregate->markPaidOn($tomorrow);
        $this->assertSame($tomorrow, $aggregate->paidOn());
        $this->assertSame($tomorrow, $aggregate->invoice()->paidOn());

        $aggregate->markUnpaid();
        $this->assertNull($aggregate->paidOn());
    }
}
