<?php

namespace App\Application\UseCase\DeleteAccountLogo;

use App\Domain\ValueObject\Id;

class DeleteAccountLogoCommand
{
    public function __construct(
        public readonly Id $accountId,
    ) {
    }
}
