<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Transaction;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

interface TransactionRepositoryInterface
{
    /** Inserts a new transaction, or updates the one with its id. */
    public function save(Transaction $transaction): Id;

    public function findById(Id $accountId, Id $transactionId): ?Transaction;

    /** @return Transaction[] */
    public function findByAccount(Id $accountId, TransactionDirection $direction): array;
}
