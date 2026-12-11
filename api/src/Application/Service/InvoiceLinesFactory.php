<?php

namespace App\Application\Service;

use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;

final class InvoiceLinesFactory
{
    /** @return InvoiceLine[] */
    public static function fromArrays(array $lines): array
    {
        return array_map(
            fn (array $line) => new InvoiceLine(
                $line['concept'],
                $line['quantity'],
                new Money($line['amount']),
                new Percentage($line['vat_percent']),
                new Percentage($line['equivalence_surcharge_percent'] ?? 0),
            ),
            $lines,
        );
    }
}
