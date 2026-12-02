<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;

class Account
{
    public function __construct(
        public readonly Id $id,
        public readonly Id $mainUserId,
        public readonly ?Iban $iban = null,
    ) {
    }

    public function withIban(?Iban $iban): self
    {
        return new self($this->id, $this->mainUserId, $iban);
    }
}
