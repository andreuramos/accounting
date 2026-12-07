<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use DateTime;

class Invoice
{
    private ?DateTime $paidOn = null;

    public function __construct(
        public readonly Id $id,
        public readonly InvoiceNumber $invoiceNumber,
        public readonly Id $emitterTaxIdentityId,
        public readonly Id $receiverTaxIdentityId,
        public readonly DateTime $dateTime,
        ?DateTime $paidOn = null,
    ) {
        if (null !== $paidOn) {
            $this->markPaidOn($paidOn);
        }
    }

    public function paidOn(): ?DateTime
    {
        return $this->paidOn;
    }

    public function markPaidOn(DateTime $paidOn): void
    {
        if ($paidOn->format('Y-m-d') < $this->dateTime->format('Y-m-d')) {
            throw new InvalidArgumentException('paid_on', 'cannot be before the invoice date');
        }

        $this->paidOn = $paidOn;
    }

    public function markUnpaid(): void
    {
        $this->paidOn = null;
    }
}
