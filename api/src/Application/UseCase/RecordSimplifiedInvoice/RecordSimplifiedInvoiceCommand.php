<?php

namespace App\Application\UseCase\RecordSimplifiedInvoice;

use App\Domain\ValueObject\Id;

class RecordSimplifiedInvoiceCommand
{
    /**
     * @param array<array{amount: int, vat_percent: float|int, concept?: string}> $lines a total per VAT
     *        rate: its base in cents, and a concept, the sales' own when left out
     */
    public function __construct(
        public readonly Id $accountId,
        public readonly \DateTime $date,
        public readonly string $concept,
        public readonly array $lines,
    ) {
    }
}
