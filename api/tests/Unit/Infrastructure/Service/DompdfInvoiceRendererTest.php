<?php

namespace Test\Unit\Infrastructure\Service;

use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Language;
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
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), Language::Spanish, null, null);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('/Subtype /Image', $pdf);
    }

    public function test_embeds_the_logo_of_the_account(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), Language::Spanish, null, new Logo(Image::png()));

        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    public function test_prints_the_iban_grouped_by_four(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), Language::Spanish, new Iban('ES9121000418450200051332'), null);

        $this->assertStringContainsString('ES91 2100 0418 4502 0005 1332', $this->textOf($pdf));
    }

    public function test_prints_no_iban_when_the_account_has_none(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), Language::Spanish, null, null);

        $this->assertStringNotContainsString('IBAN', $this->textOf($pdf));
    }

    public function test_prints_the_equivalence_surcharge_rate_per_line_and_its_total(): void
    {
        $pdf = (new DompdfInvoiceRenderer())(
            $this->invoice(new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21), new Percentage(5.2))),
            Language::Spanish,
            null,
            null
        );

        $text = $this->textOf($pdf);
        $this->assertStringContainsString('R.E.', $text);
        $this->assertStringContainsString('5,20', $text);
        $this->assertStringContainsString('Recargo de Equivalencia:', $text);
        $this->assertStringContainsString('1,95', $text);
        $this->assertStringContainsString('47,33', $text);
    }

    public function test_prints_no_equivalence_surcharge_when_no_line_has_it(): void
    {
        $pdf = (new DompdfInvoiceRenderer())($this->invoice(), Language::Spanish, null, null);

        $text = $this->textOf($pdf);
        $this->assertStringNotContainsString('R.E.', $text);
        $this->assertStringNotContainsString('Recargo', $text);
    }

    /** @dataProvider translatedInvoices */
    public function test_writes_the_invoice_in_the_language(Language $language, array $expected): void
    {
        $line = new InvoiceLine('Capsa', 1, new Money(123450), new Percentage(21), new Percentage(5.2));

        $text = $this->textOf((new DompdfInvoiceRenderer())(
            $this->invoice($line),
            $language,
            new Iban('ES9121000418450200051332'),
            null,
        ));

        foreach ($expected as $fragment) {
            $this->assertStringContainsString(mb_convert_encoding($fragment, 'Windows-1252', 'UTF-8'), $text);
        }
    }

    public function translatedInvoices(): array
    {
        return [
            'Spanish' => [
                Language::Spanish,
                ['FACTURA', 'Dirección:', 'Base Imponible:', 'Pago por', '28/11/2026', "1.234,50\u{00A0}€", "5,20\u{00A0}%"],
            ],
            'Catalan' => [
                Language::Catalan,
                ['FACTURA', 'Adreça:', 'Base imposable:', 'Pagament per', '28/11/2026', "1.234,50\u{00A0}€", "5,20\u{00A0}%"],
            ],
            'English' => [
                Language::English,
                ['INVOICE', 'Address:', 'Taxable base:', 'Payment by', '28 November 2026', '€1,234.50', '5.20%'],
            ],
        ];
    }

    public function test_every_language_translates_the_same_texts(): void
    {
        $directory = dirname((new \ReflectionClass(DompdfInvoiceRenderer::class))->getFileName());
        $keys = fn (Language $language) => array_keys(
            require "$directory/InvoiceTemplate/translations/{$language->value}.php"
        );

        foreach (Language::cases() as $language) {
            $this->assertSame($keys(Language::Spanish), $keys($language), $language->name);
        }
    }

    private function textOf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        return implode("\n", array_map(fn (string $stream) => @gzuncompress($stream) ?: $stream, $streams[1]));
    }

    private function invoice(?InvoiceLine $line = null): InvoiceAggregate
    {
        return new InvoiceAggregate(
            new Invoice(new Id(9), new InvoiceNumber('2026-00001'), new Id(1), new Id(2), new \DateTime('2026-11-28')),
            [$line ?? new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
            new TaxIdentity(new Id(1), "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new TaxIdentity(new Id(2), "Jaume Pons", "43186666T", new Address("C Major 23", "07001")),
        );
    }
}
