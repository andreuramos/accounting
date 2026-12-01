<?php

namespace App\Domain\ValueObject;

class InvoiceLine
{
    public function __construct(
        public readonly string $product,
        public readonly int $quantity,
        public readonly Money $amount,
        public readonly Percentage $vat_percentage,
    ) {
    }

    public function baseAmount(): Money
    {
        return new Money($this->amount->amountCents * $this->quantity);
    }

    public function vatAmount(): Money
    {
        // rounded per line, like the invoice VAT total
        return new Money((int) round(
            $this->amount->amountCents *
            $this->vat_percentage->value *
            $this->quantity
            / 100
        ));
    }

    public function totalAmount(): Money
    {
        return new Money(
            $this->baseAmount()->amountCents +
            $this->vatAmount()->amountCents
        );
    }
}
