<?php

namespace App\Application\DTO;

use App\Domain\Entities\InvoiceAggregate;

class ExposableInvoices
{
    private array $exposableInvoiceData = [];

    public function __construct(array $invoices)
    {
        /** @var InvoiceAggregate $invoice */
        foreach ($invoices as $invoice) {
            $this->exposableInvoiceData[] = [
                "invoice_number" => $invoice->invoiceNumber()->number,
                "invoice_date" => $invoice->invoiceDate()->format("Y-m-d"),
                "emitter_tax_name" => $invoice->emitterTaxName(),
                "emitter_tax_number" => $invoice->emitterTaxNumber(),
                "emitter_tax_address" => $invoice->emitterTaxAddress(),
                "receiver_tax_name" => $invoice->receiverTaxName(),
                "receiver_tax_number" => $invoice->receiverTaxNumber(),
                "receiver_tax_address" => $invoice->receiverTaxAddress(),
                "base_amount" => (string) $invoice->baseAmount(),
                "vat_amount" => (string) $invoice->vatAmount(),
                "total_amount" => (string) $invoice->totalAmount(),
                "base_amount_cents" => $invoice->baseAmount()->amountCents,
                "vat_amount_cents" => $invoice->vatAmount()->amountCents,
                "total_amount_cents" => $invoice->totalAmount()->amountCents,
                "receiver_name" => $invoice->receiverBusiness()->name,
                "receiver_tax_address_street" => $invoice->receiverBusiness()->taxAddress->street,
                "receiver_tax_address_zip_code" => $invoice->receiverBusiness()->taxAddress->zip,
            ];
        }
    }

    public function __toArray(): array
    {
        return $this->exposableInvoiceData;
    }
}
