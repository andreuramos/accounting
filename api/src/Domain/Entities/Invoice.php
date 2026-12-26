<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceNumber;
use DateTime;

class Invoice
{
    private ?DateTime $paidOn = null;

    /**
     * @param ?InvoiceNumber $invoiceNumber null only on a simplified invoice
     * @param ?Id $receiverTaxIdentityId null only on a simplified invoice
     */
    public function __construct(
        public readonly Id $id,
        public readonly ?InvoiceNumber $invoiceNumber,
        public readonly Id $emitterTaxIdentityId,
        public readonly ?Id $receiverTaxIdentityId,
        public readonly DateTime $dateTime,
        ?DateTime $paidOn = null,
        public readonly InvoiceKind $kind = InvoiceKind::Full,
    ) {
        $this->guardKind();
        if (null !== $paidOn) {
            $this->markPaidOn($paidOn);
        }
    }

    public static function simplified(Id $id, Id $emitterTaxIdentityId, DateTime $date): self
    {
        return new self($id, null, $emitterTaxIdentityId, null, $date, $date, InvoiceKind::Simplified);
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

    private function guardKind(): void
    {
        if (InvoiceKind::Simplified === $this->kind) {
            if (null !== $this->invoiceNumber || null !== $this->receiverTaxIdentityId) {
                throw new InvalidArgumentException('kind', 'a simplified invoice has no number and no customer');
            }

            return;
        }
        if (null === $this->invoiceNumber || null === $this->receiverTaxIdentityId) {
            throw new InvalidArgumentException('kind', 'a full invoice needs a number and a customer');
        }
    }
}
