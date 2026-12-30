<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use DateTime;

abstract class Invoice
{
    public readonly Money $baseAmount;
    public readonly Money $vatAmount;
    public readonly Money $equivalenceSurchargeAmount;
    protected ?DateTime $paidOn = null;

    /** @param InvoiceLine[] $lines */
    public function __construct(
        public readonly Id $id,
        public readonly TaxIdentity $emitter,
        public readonly DateTime $date,
        public readonly array $lines,
    ) {
        $this->guardLines();
        [$this->baseAmount, $this->vatAmount, $this->equivalenceSurchargeAmount] = $this->addUpLines();
    }

    abstract public function kind(): InvoiceKind;

    public function paidOn(): ?DateTime
    {
        return $this->paidOn;
    }

    public function totalAmount(): Money
    {
        return new Money(
            $this->baseAmount->amountCents +
            $this->vatAmount->amountCents +
            $this->equivalenceSurchargeAmount->amountCents
        );
    }

    private function guardLines(): void
    {
        if (empty($this->lines)) {
            throw new InvalidArgumentException('invoice lines', 'cannot be empty');
        }
        foreach ($this->lines as $line) {
            if (!($line instanceof InvoiceLine)) {
                throw new InvalidArgumentException('invoice lines', 'is not an InvoiceLine instance');
            }
        }
    }

    /** @return array{Money, Money, Money} */
    private function addUpLines(): array
    {
        $base = $vat = $surcharge = 0;
        foreach ($this->lines as $line) {
            $base += $line->baseAmount()->amountCents;
            $vat += $line->vatAmount()->amountCents;
            $surcharge += $line->equivalenceSurchargeAmount()->amountCents;
        }

        return [new Money($base), new Money($vat), new Money($surcharge)];
    }
}
