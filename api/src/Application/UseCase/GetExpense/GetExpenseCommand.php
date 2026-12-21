<?php

namespace App\Application\UseCase\GetExpense;

use App\Domain\ValueObject\Id;

class GetExpenseCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly Id $expenseId,
    ) {
    }
}
