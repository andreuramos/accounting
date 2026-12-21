<?php

namespace App\Application\UseCase\ReceiveInvoice;

use App\Domain\Entities\User;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;

class ReceiveInvoiceCommand
{
    public function __construct(
        public readonly User $user,
        public readonly string $provider_name,
        public readonly string $provider_tax_name,
        public readonly string $provider_tax_number,
        public readonly string $provider_tax_address,
        public readonly string $provider_tax_zip_code,
        public readonly string $invoice_number,
        public readonly string $date,
        public readonly array $lines,
        public readonly ExpenseCategory $category,
        public readonly string $concept,
        public readonly ?\DateTime $paid_on = null,
        public readonly ?Deductibility $deductibility = null,
    ) {
    }
}
