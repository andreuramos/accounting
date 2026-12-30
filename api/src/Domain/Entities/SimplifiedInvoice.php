<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use DateTime;

/** A day's or an event's sales, with no customer and no number, paid on the spot */
final class SimplifiedInvoice extends Invoice
{
    public function __construct(Id $id, TaxIdentity $emitter, DateTime $date, array $lines)
    {
        parent::__construct($id, $emitter, $date, $lines);
        $this->guardNoEquivalenceSurcharge();
        $this->paidOn = $date;
    }

    public function kind(): InvoiceKind
    {
        return InvoiceKind::Simplified;
    }

    private function guardNoEquivalenceSurcharge(): void
    {
        foreach ($this->lines as $line) {
            // a shop under the equivalence surcharge regime gets a full invoice, with its tax number
            if (0.0 !== $line->equivalence_surcharge_percentage->value) {
                throw new InvalidArgumentException(
                    'equivalence_surcharge_percent',
                    'a simplified invoice has no equivalence surcharge',
                );
            }
        }
    }
}
