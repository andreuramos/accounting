<?php

namespace App\Application\UseCase\UpdateBusiness;

use App\Domain\ValueObject\Id;

class UpdateBusinessCommand
{
    // a null field keeps its current value
    public function __construct(
        public readonly Id $accountId,
        public readonly Id $businessId,
        public readonly ?string $name = null,
        public readonly ?string $taxName = null,
        public readonly ?string $taxNumber = null,
        public readonly ?string $taxAddress = null,
        public readonly ?string $taxZipCode = null,
    ) {
    }
}
