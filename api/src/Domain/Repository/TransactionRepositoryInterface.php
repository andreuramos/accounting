<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Transaction;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

interface TransactionRepositoryInterface
{
    public function save(Transaction $transaction): Id;

    /** @return Transaction[] */
    public function findByAccount(Id $accountId, TransactionDirection $direction): array;
}
