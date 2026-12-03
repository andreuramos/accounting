<?php

namespace Test\Unit\Infrastructure\Service;

use App\Domain\Entities\Business;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Logo;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Infrastructure\Service\DompdfInvoiceRenderer;
use PHPUnit\Framework\TestCase;
use Test\Fixtures\Image;

class DompdfInvoiceRendererTest extends TestCase
{
    public function test_renders_a_pdf_without_logo_when_the_account_has_none(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), null, null);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('/Subtype /Image', $pdf);
    }

    public function test_embeds_the_logo_of_the_account(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), null, new Logo(Image::png()));

        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    public function test_prints_the_iban_grouped_by_four(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), new Iban('ES9121000418450200051332'), null);

        $this->assertStringContainsString('ES91 2100 0418 4502 0005 1332', $this->textOf($pdf));
    }

    public function test_prints_no_iban_when_the_account_has_none(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), null, null);

        $this->assertStringNotContainsString('IBAN', $this->textOf($pdf));
    }

    private function textOf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        return implode("\n", array_map(fn (string $stream) => @gzuncompress($stream) ?: $stream, $streams[1]));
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
