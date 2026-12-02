<?php

namespace App\Application\UseCase\UpdateAccount;

use App\Domain\ValueObject\Id;

class UpdateAccountCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly ?string $iban,
    ) {
    }
}
