<?php

namespace App\Application\UseCase\GetInvoice;

use App\Domain\ValueObject\Id;

class GetInvoiceCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly string $invoiceNumber,
    ) {
    }
}
