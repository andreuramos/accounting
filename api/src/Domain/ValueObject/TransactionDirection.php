<?php

namespace App\Domain\ValueObject;

enum TransactionDirection: string
{
    case Income = 'income';
    case Expense = 'expense';
}
