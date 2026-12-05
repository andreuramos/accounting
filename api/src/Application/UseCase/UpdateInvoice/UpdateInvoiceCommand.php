<?php

namespace App\Application\UseCase\UpdateInvoice;

use App\Domain\ValueObject\Id;

class UpdateInvoiceCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly string $invoiceNumber,
        public readonly ?\DateTime $paidOn,
    ) {
    }
}
