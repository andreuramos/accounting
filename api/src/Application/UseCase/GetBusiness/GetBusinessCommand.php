<?php

namespace App\Application\UseCase\GetBusiness;

use App\Domain\ValueObject\Id;

class GetBusinessCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly Id $businessId,
    ) {
    }
}
