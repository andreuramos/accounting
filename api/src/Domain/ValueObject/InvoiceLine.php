<?php

namespace App\Domain\ValueObject;

class InvoiceLine
{
    public function __construct(
        public readonly string $product,
        public readonly int $quantity,
        public readonly Money $amount,
        public readonly Percentage $vat_percentage,
        public readonly Percentage $equivalence_surcharge_percentage = new Percentage(0),
    ) {
        EquivalenceSurchargeRates::guardAllowedFor($this->equivalence_surcharge_percentage, $this->vat_percentage);
    }

    public function baseAmount(): Money
    {
        return new Money($this->amount->amountCents * $this->quantity);
    }

    public function vatAmount(): Money
    {
        return $this->percentageOfBase($this->vat_percentage);
    }

    public function equivalenceSurchargeAmount(): Money
    {
        return $this->percentageOfBase($this->equivalence_surcharge_percentage);
    }

    public function totalAmount(): Money
    {
        return new Money(
            $this->baseAmount()->amountCents +
            $this->vatAmount()->amountCents +
            $this->equivalenceSurchargeAmount()->amountCents
        );
    }

    private function percentageOfBase(Percentage $percentage): Money
    {
        // rounded per line: the invoice totals add up the rounded line amounts
        return new Money((int) round(
            $this->amount->amountCents *
            $percentage->value *
            $this->quantity
            / 100
        ));
    }
}
