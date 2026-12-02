<?php

namespace App\Infrastructure\Service;

use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\InvoiceLine;
use Dompdf\Dompdf;
use Dompdf\Options;
use League\Plates\Engine;

class DompdfInvoiceRenderer implements InvoiceRendererInterface
{
    private const DEFAULT_LOGO_PATH = __DIR__ . "/../../../uploads/moixa.png";

    public function __construct(
        private readonly string $logoPath = self::DEFAULT_LOGO_PATH,
    ) {
    }

    public function __invoke(InvoiceAggregate $invoiceAggregate, ?Iban $iban): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(true);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->renderTemplate($invoiceAggregate, $iban));
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    private function renderTemplate(InvoiceAggregate $invoiceAggregate, ?Iban $iban): string
    {
        $template = new Engine(__DIR__ . '/InvoiceTemplate');

        $invoice_lines = [];
        /** @var InvoiceLine $invoice_line */
        foreach ($invoiceAggregate->invoiceLines() as $invoice_line) {
            $invoice_lines[] = [
                'concept' => $invoice_line->product,
                'price' => $invoice_line->amount,
                'quantity' => $invoice_line->quantity,
                'vat' => $invoice_line->vatAmount(),
                'vat_percent' => $invoice_line->vat_percentage,
                'line_total' => $invoice_line->totalAmount(),
            ];
        }

        return $template->render('invoice', [
            'invoiceNumber' => (string)$invoiceAggregate->invoiceNumber(),
            'date' => $invoiceAggregate->invoiceDate()->format('d-m-Y'),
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
            'baseAmount' => $invoiceAggregate->baseAmount(),
            'vatAmount' => $invoiceAggregate->vatAmount(),
            'totalAmount' => $invoiceAggregate->totalAmount(),
            'iban' => $iban?->formatted(),
            'logo' => $this->getLogoContents(),
        ]);
    }

    private function getLogoContents(): ?string
    {
        if (!is_file($this->logoPath)) {
            return null;
        }
        $image = file_get_contents($this->logoPath);
        if (false === $image) {
            return null;
        }

        return "data:image/png;base64," . base64_encode($image);
    }
}
