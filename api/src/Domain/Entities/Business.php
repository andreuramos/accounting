<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Id;

class Business
{
    public function __construct(
        public readonly Id $id,
        public readonly Id $accountId,
        public readonly string $name,
        public readonly TaxIdentity $taxIdentity,
    ) {
    }
}
