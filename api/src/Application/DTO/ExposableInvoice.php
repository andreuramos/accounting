<?php

namespace App\Application\DTO;

use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\InvoiceLine;

/**
 * An invoice as the API exposes it: amounts both formatted and in cents.
 */
class ExposableInvoice
{
    public static function summary(InvoiceAggregate $invoice): array
    {
        return [
            "kind" => $invoice->kind()->value,
            "invoice_number" => $invoice->invoiceNumber()?->number,
            "invoice_date" => $invoice->invoiceDate()->format("Y-m-d"),
            "paid_on" => $invoice->paidOn()?->format("Y-m-d"),
            "emitter_tax_name" => $invoice->emitterTaxName(),
            "emitter_tax_number" => $invoice->emitterTaxNumber(),
            "emitter_tax_address" => $invoice->emitterTaxAddress(),
            "receiver_tax_name" => $invoice->receiverTaxName(),
            "receiver_tax_number" => $invoice->receiverTaxNumber(),
            "receiver_tax_address" => $invoice->receiverTaxAddress(),
            "base_amount" => (string) $invoice->baseAmount(),
            "vat_amount" => (string) $invoice->vatAmount(),
            "equivalence_surcharge_amount" => (string) $invoice->equivalenceSurchargeAmount(),
            "total_amount" => (string) $invoice->totalAmount(),
            "base_amount_cents" => $invoice->baseAmount()->amountCents,
            "vat_amount_cents" => $invoice->vatAmount()->amountCents,
            "equivalence_surcharge_amount_cents" => $invoice->equivalenceSurchargeAmount()->amountCents,
            "total_amount_cents" => $invoice->totalAmount()->amountCents,
            "counterparty_id" => $invoice->counterpartyId()?->getInt(),
            "counterparty_name" => $invoice->counterpartyName(),
            "receiver_tax_address_street" => $invoice->receiverTaxIdentity()?->taxAddress->street,
            "receiver_tax_address_zip_code" => $invoice->receiverTaxIdentity()?->taxAddress->zip,
            "transaction_id" => $invoice->transactionId()?->getInt(),
            "concept" => $invoice->transactionDescription(),
        ];
    }

    /**
     * The summary plus its lines, in the order they were invoiced.
     */
    public static function withLines(InvoiceAggregate $invoice): array
    {
        return self::summary($invoice) + [
            "lines" => array_map(
                fn (InvoiceLine $line) => [
                    "concept" => $line->product,
                    "quantity" => $line->quantity,
                    "unit_price_cents" => $line->amount->amountCents,
                    "vat_percent" => $line->vat_percentage->value,
                    "base_amount_cents" => $line->baseAmount()->amountCents,
                    "vat_amount_cents" => $line->vatAmount()->amountCents,
                    "equivalence_surcharge_percent" => $line->equivalence_surcharge_percentage->value,
                    "equivalence_surcharge_amount_cents" => $line->equivalenceSurchargeAmount()->amountCents,
                    "total_amount_cents" => $line->totalAmount()->amountCents,
                ],
                $invoice->invoiceLines(),
            ),
        ];
    }
}
