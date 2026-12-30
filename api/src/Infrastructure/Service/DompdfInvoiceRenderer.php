<?php

namespace App\Infrastructure\Service;

use App\Domain\Entities\FullInvoice;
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
        FullInvoice $invoice,
        Language $language,
        ?Iban $iban,
        ?Logo $logo,
    ): string {
        $options = new Options();
        $options->setIsRemoteEnabled(true);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->renderTemplate($invoice, $language, $iban, $logo));
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    private function renderTemplate(
        FullInvoice $invoice,
        Language $language,
        ?Iban $iban,
        ?Logo $logo,
    ): string {
        $template = new Engine(__DIR__ . '/InvoiceTemplate');
        $format = new LocalizedFormatter($language);

        $invoice_lines = [];
        /** @var InvoiceLine $invoice_line */
        foreach ($invoice->lines as $invoice_line) {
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
            'invoiceNumber' => (string)$invoice->number,
            'date' => $format->date($invoice->date),
            'emitter' => [
                'tax_name' => $invoice->emitter->taxName,
                'tax_id' => $invoice->emitter->taxNumber,
                'address' => (string)$invoice->emitter->taxAddress,
            ],
            'receiver' => [
                'tax_name' => $invoice->receiver->taxName,
                'tax_id' => $invoice->receiver->taxNumber,
                'address' => (string)$invoice->receiver->taxAddress,
            ],
            'lines' => $invoice_lines,
            'baseAmount' => $format->money($invoice->baseAmount),
            'vatAmount' => $format->money($invoice->vatAmount),
            'hasEquivalenceSurcharge' => $this->hasEquivalenceSurcharge($invoice),
            'equivalenceSurchargeAmount' => $format->money($invoice->equivalenceSurchargeAmount),
            'totalAmount' => $format->money($invoice->totalAmount()),
            'iban' => $iban?->formatted(),
            'logo' => $logo?->dataUri(),
        ]);
    }

    private function hasEquivalenceSurcharge(FullInvoice $invoice): bool
    {
        foreach ($invoice->lines as $invoiceLine) {
            if ($invoiceLine->equivalence_surcharge_percentage->value > 0) {
                return true;
            }
        }
        return false;
    }
}
