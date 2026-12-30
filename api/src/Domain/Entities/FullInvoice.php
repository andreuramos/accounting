<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceNumber;
use DateTime;

final class FullInvoice extends Invoice
{
    public function __construct(
        Id $id,
        public readonly InvoiceNumber $number,
        TaxIdentity $emitter,
        public readonly TaxIdentity $receiver,
        DateTime $date,
        array $lines,
        ?DateTime $paidOn = null,
    ) {
        parent::__construct($id, $emitter, $date, $lines);
        if (null !== $paidOn) {
            $this->markPaidOn($paidOn);
        }
    }

    public function kind(): InvoiceKind
    {
        return InvoiceKind::Full;
    }

    public function markPaidOn(DateTime $paidOn): void
    {
        if ($paidOn->format('Y-m-d') < $this->date->format('Y-m-d')) {
            throw new InvalidArgumentException('paid_on', 'cannot be before the invoice date');
        }

        $this->paidOn = $paidOn;
    }

    public function markUnpaid(): void
    {
        $this->paidOn = null;
    }
}
