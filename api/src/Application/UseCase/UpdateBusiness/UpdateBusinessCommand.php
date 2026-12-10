<?php

namespace App\Application\UseCase\UpdateBusiness;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;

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
        public readonly ?Language $language = null,
        public readonly bool $removeLanguage = false,
    ) {
    }
}
