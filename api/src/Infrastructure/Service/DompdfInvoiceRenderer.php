<?php

namespace App\Infrastructure\Service;

use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\Logo;
use Dompdf\Dompdf;
use Dompdf\Options;
use League\Plates\Engine;

class DompdfInvoiceRenderer implements InvoiceRendererInterface
{
    public function __invoke(
        InvoiceAggregate $invoiceAggregate,
        Language $language,
        ?Iban $iban,
        ?Logo $logo,
    ): string {
        $options = new Options();
        $options->setIsRemoteEnabled(true);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->renderTemplate($invoiceAggregate, $language, $iban, $logo));
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    private function renderTemplate(
        InvoiceAggregate $invoiceAggregate,
        Language $language,
        ?Iban $iban,
        ?Logo $logo,
    ): string {
        $template = new Engine(__DIR__ . '/InvoiceTemplate');
        $format = new LocalizedFormatter($language);

        $invoice_lines = [];
        /** @var InvoiceLine $invoice_line */
        foreach ($invoiceAggregate->invoiceLines() as $invoice_line) {
            $invoice_lines[] = [
                'concept' => $invoice_line->product,
                'price' => $format->money($invoice_line->amount),
                'quantity' => $invoice_line->quantity,
                'vat_percent' => $format->percentage($invoice_line->vat_percentage),
                'equivalence_surcharge_percent' => $format->percentage(
                    $invoice_line->equivalence_surcharge_percentage
                ),
                'line_total' => $format->money($invoice_line->totalAmount()),
            ];
        }

        return $template->render('invoice', [
            'language' => $language->value,
            'text' => require __DIR__ . "/InvoiceTemplate/translations/{$language->value}.php",
            'invoiceNumber' => (string)$invoiceAggregate->invoiceNumber(),
            'date' => $format->date($invoiceAggregate->invoiceDate()),
            'emitter' => [
                'tax_name' => $invoiceAggregate->emitterTaxName(),
                'tax_id' => $invoiceAggregate->emitterTaxNumber(),
                'address' => $invoiceAggregate->emitterTaxAddress(),
            ],
            'receiver' => [
                'tax_name' => $invoiceAggregate->receiverTaxName(),
                'tax_id' => $invoiceAggregate->receiverTaxNumber(),
                'address' => $invoiceAggregate->receiverTaxAddress(),
            ],
            'lines' => $invoice_lines,
            'baseAmount' => $format->money($invoiceAggregate->baseAmount()),
            'vatAmount' => $format->money($invoiceAggregate->vatAmount()),
            'hasEquivalenceSurcharge' => $this->hasEquivalenceSurcharge($invoiceAggregate),
            'equivalenceSurchargeAmount' => $format->money($invoiceAggregate->equivalenceSurchargeAmount()),
            'totalAmount' => $format->money($invoiceAggregate->totalAmount()),
            'iban' => $iban?->formatted(),
            'logo' => $logo?->dataUri(),
        ]);
    }

    private function hasEquivalenceSurcharge(InvoiceAggregate $invoiceAggregate): bool
    {
        foreach ($invoiceAggregate->invoiceLines() as $invoiceLine) {
            if ($invoiceLine->equivalence_surcharge_percentage->value > 0) {
                return true;
            }
        }
        return false;
    }
}
