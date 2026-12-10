<?php

namespace App\Application\UseCase\GetInvoices;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceDirection;

class GetInvoicesCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly ?\DateTime $fromDate = null,
        public readonly ?\DateTime $toDate = null,
        public readonly ?string $emitterTaxNumber = null,
        public readonly ?string $receiverTaxNumber = null,
        public readonly ?bool $paid = null,
        public readonly ?InvoiceDirection $direction = null,
    ) {
    }
}
