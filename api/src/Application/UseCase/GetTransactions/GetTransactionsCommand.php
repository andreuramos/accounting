<?php

namespace App\Application\UseCase\GetTransactions;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

class GetTransactionsCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly TransactionDirection $direction,
        public readonly ?\DateTime $from = null,
        public readonly ?\DateTime $to = null,
    ) {
    }
}
