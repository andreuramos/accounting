<?php

namespace App\Application\UseCase\GetInvoicePdf;

use App\Domain\ValueObject\Id;

class GetInvoicePdfCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly string $invoiceNumber,
    ) {
    }
}
