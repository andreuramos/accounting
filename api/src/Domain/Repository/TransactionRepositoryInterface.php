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

    /**
     * @param Id[] $invoiceIds
     * @return array<int, Transaction> the income or expense each invoice is booked as, by invoice id
     */
    public function findByInvoiceIds(Id $accountId, array $invoiceIds): array;

    /** @return Transaction[] the latest first, dated from $from to $to, both inclusive */
    public function findByAccount(
        Id $accountId,
        TransactionDirection $direction,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
    ): array;
}
