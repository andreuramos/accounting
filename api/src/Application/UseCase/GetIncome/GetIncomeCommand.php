<?php

namespace App\Application\UseCase\GetIncome;

use App\Domain\ValueObject\Id;

class GetIncomeCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly Id $incomeId,
    ) {
    }
}
