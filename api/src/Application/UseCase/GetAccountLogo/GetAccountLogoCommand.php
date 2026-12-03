<?php

namespace App\Application\UseCase\GetAccountLogo;

use App\Domain\ValueObject\Id;

class GetAccountLogoCommand
{
    public function __construct(
        public readonly Id $accountId,
    ) {
    }
}
