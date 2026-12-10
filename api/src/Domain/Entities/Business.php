<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;

class Business
{
    public function __construct(
        public readonly Id $id,
        public readonly Id $accountId,
        public readonly string $name,
        public readonly TaxIdentity $taxIdentity,
        // null: the default language of the account
        public readonly ?Language $language = null,
    ) {
    }

    public function withName(string $name): self
    {
        return new self($this->id, $this->accountId, $name, $this->taxIdentity, $this->language);
    }

    public function withLanguage(?Language $language): self
    {
        return new self($this->id, $this->accountId, $this->name, $this->taxIdentity, $language);
    }

    public function withTaxData(string $taxName, string $taxNumber, Address $taxAddress): self
    {
        $changed = new TaxIdentity(new Id(null), $taxName, $taxNumber, $taxAddress);
        if ($changed->hasSameDataAs($this->taxIdentity)) {
            return $this;
        }

        return new self($this->id, $this->accountId, $this->name, $changed, $this->language);
    }
}
