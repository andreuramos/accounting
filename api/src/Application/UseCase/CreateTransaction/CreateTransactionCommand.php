<?php

namespace App\Application\UseCase\CreateTransaction;

use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

class CreateTransactionCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly TransactionDirection $direction,
        public readonly int $amountCents,
        public readonly string $description,
        public readonly string $date,
        public readonly ?ExpenseCategory $category = null,
        public readonly ?Deductibility $deductibility = null,
    ) {
    }
}
