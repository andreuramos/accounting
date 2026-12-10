<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Domain\Entities\User;
use App\Domain\ValueObject\Language;

class EmitInvoiceCommand
{
    public function __construct(
        public readonly User $user,
        public readonly string $customerName,
        public readonly string $customerTaxName,
        public readonly string $customerTaxNumber,
        public readonly string $customerTaxAddress,
        public readonly string $customerTaxZipCode,
        public readonly \DateTime $date,
        public readonly array $invoiceLines,
        public readonly ?Language $customerLanguage = null,
    ) {
    }
}
