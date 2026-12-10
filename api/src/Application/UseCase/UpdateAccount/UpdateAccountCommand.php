<?php

namespace App\Application\UseCase\UpdateAccount;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;

class UpdateAccountCommand
{
    // a null field keeps its current value
    public function __construct(
        public readonly Id $accountId,
        public readonly ?string $iban = null,
        public readonly bool $removeIban = false,
        public readonly ?Language $defaultLanguage = null,
    ) {
    }
}
