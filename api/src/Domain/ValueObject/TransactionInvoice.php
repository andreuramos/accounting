<?php

namespace App\Domain\ValueObject;

class TransactionInvoice
{
    public function __construct(
        public readonly InvoiceNumber $invoiceNumber,
        public readonly string $counterpartyName,
        public readonly ?\DateTime $paidOn,
    ) {
    }
}
