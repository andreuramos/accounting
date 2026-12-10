<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;

class TaxIdentity
{
    public function __construct(
        public readonly Id $id,
        public readonly string $taxName,
        public readonly string $taxNumber,
        public readonly Address $taxAddress,
    ) {
    }

    public function hasSameDataAs(self $other): bool
    {
        return $this->taxName === $other->taxName
            && $this->taxNumber === $other->taxNumber
            && $this->taxAddress->street === $other->taxAddress->street
            && $this->taxAddress->zip === $other->taxAddress->zip;
    }
}
