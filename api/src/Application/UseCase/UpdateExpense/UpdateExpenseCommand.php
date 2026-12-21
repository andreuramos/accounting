<?php

namespace App\Application\UseCase\UpdateExpense;

use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;

class UpdateExpenseCommand
{
    // a null field keeps its current value
    public function __construct(
        public readonly Id $accountId,
        public readonly Id $expenseId,
        public readonly ?ExpenseCategory $category = null,
        public readonly ?Deductibility $deductibility = null,
    ) {
    }
}
