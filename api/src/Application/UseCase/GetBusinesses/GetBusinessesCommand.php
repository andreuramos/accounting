<?php

namespace App\Application\UseCase\GetBusinesses;

use App\Domain\ValueObject\Id;

class GetBusinessesCommand
{
    public function __construct(
        public readonly Id $accountId,
    ) {
    }
}
