<?php

namespace App\Application\DTO;

use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\Transaction;
use App\Domain\ValueObject\InvoiceLine;

/**
 * An invoice as the API exposes it: amounts both formatted and in cents.
 */
class ExposableInvoice
{
    /**
     * @param ?Business $counterparty the business on the other side from the account's own
     * @param ?Transaction $booking the income or expense the invoice is booked as
     */
    public static function summary(Invoice $invoice, ?Business $counterparty, ?Transaction $booking): array
    {
        $receiver = $invoice instanceof FullInvoice ? $invoice->receiver : null;

        return [
            "kind" => $invoice->kind()->value,
            "invoice_number" => $invoice instanceof FullInvoice ? $invoice->number->number : null,
            "invoice_date" => $invoice->date->format("Y-m-d"),
            "paid_on" => $invoice->paidOn()?->format("Y-m-d"),
            "emitter_tax_name" => $invoice->emitter->taxName,
            "emitter_tax_number" => $invoice->emitter->taxNumber,
            "emitter_tax_address" => (string) $invoice->emitter->taxAddress,
            "receiver_tax_name" => $receiver?->taxName,
            "receiver_tax_number" => $receiver?->taxNumber,
            "receiver_tax_address" => null === $receiver ? null : (string) $receiver->taxAddress,
            "base_amount" => (string) $invoice->baseAmount,
            "vat_amount" => (string) $invoice->vatAmount,
            "equivalence_surcharge_amount" => (string) $invoice->equivalenceSurchargeAmount,
            "total_amount" => (string) $invoice->totalAmount(),
            "base_amount_cents" => $invoice->baseAmount->amountCents,
            "vat_amount_cents" => $invoice->vatAmount->amountCents,
            "equivalence_surcharge_amount_cents" => $invoice->equivalenceSurchargeAmount->amountCents,
            "total_amount_cents" => $invoice->totalAmount()->amountCents,
            "counterparty_id" => $counterparty?->id->getInt(),
            "counterparty_name" => $counterparty?->name,
            "receiver_tax_address_street" => $receiver?->taxAddress->street,
            "receiver_tax_address_zip_code" => $receiver?->taxAddress->zip,
            "transaction_id" => $booking?->id->getInt(),
            "concept" => $booking?->description,
        ];
    }

    /**
     * The summary plus its lines, in the order they were invoiced.
     */
    public static function withLines(Invoice $invoice, ?Business $counterparty, ?Transaction $booking): array
    {
        return self::summary($invoice, $counterparty, $booking) + [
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
                $invoice->lines,
            ),
        ];
    }
}
