<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;

class Account
{
    public function __construct(
        public readonly Id $id,
        public readonly Id $mainUserId,
        public readonly ?Iban $iban = null,
        public readonly ?Id $businessId = null,
        public readonly Language $defaultLanguage = Language::Spanish,
    ) {
    }

    public function withIban(?Iban $iban): self
    {
        return new self($this->id, $this->mainUserId, $iban, $this->businessId, $this->defaultLanguage);
    }

    public function withBusiness(Id $businessId): self
    {
        return new self($this->id, $this->mainUserId, $this->iban, $businessId, $this->defaultLanguage);
    }

    public function withDefaultLanguage(Language $language): self
    {
        return new self($this->id, $this->mainUserId, $this->iban, $this->businessId, $language);
    }
}
