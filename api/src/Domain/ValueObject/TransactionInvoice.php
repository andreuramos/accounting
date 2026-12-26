<?php

namespace App\Domain\ValueObject;

class TransactionInvoice
{
    /** @param ?InvoiceNumber $invoiceNumber null on a simplified invoice, which has no customer either */
    public function __construct(
        public readonly ?InvoiceNumber $invoiceNumber,
        public readonly ?string $counterpartyName,
        public readonly ?\DateTime $paidOn,
        public readonly Money $vatAmount,
        public readonly Money $totalAmount,
    ) {
    }
}
