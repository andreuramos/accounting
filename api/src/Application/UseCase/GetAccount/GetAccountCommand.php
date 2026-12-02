<?php

namespace App\Application\UseCase\GetAccount;

use App\Domain\ValueObject\Id;

class GetAccountCommand
{
    public function __construct(
        public readonly Id $accountId,
    ) {
    }
}
