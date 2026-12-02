<?php

namespace Test\Unit\Infrastructure\Service;

use App\Domain\Entities\Business;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Infrastructure\Service\DompdfInvoiceRenderer;
use PHPUnit\Framework\TestCase;

class DompdfInvoiceRendererTest extends TestCase
{
    public function test_renders_a_pdf_without_logo_when_the_logo_file_is_missing(): void
    {
        $renderer = new DompdfInvoiceRenderer('/does/not/exist/logo.png');

        $pdf = $renderer($this->invoice());

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    private function invoice(): InvoiceAggregate
    {
        return new InvoiceAggregate(
            new Invoice(new Id(9), new InvoiceNumber('2026-00001'), new Id(1), new Id(2), new \DateTime('2026-11-28')),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
            new Business(new Id(1), "Moixa", "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new Business(new Id(2), "Atomic Garden", "Jaume Pons", "43186666T", new Address("C Major 23", "07001")),
        );
    }
}
