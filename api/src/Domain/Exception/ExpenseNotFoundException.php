<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id;

class ExpenseNotFoundException extends \Exception
{
    public function __construct(Id $expenseId)
    {
        parent::__construct("Expense $expenseId not found");
    }
}
