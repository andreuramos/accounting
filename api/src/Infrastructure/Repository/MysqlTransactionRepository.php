<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PDO;

class MysqlTransactionRepository implements TransactionRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Transaction $transaction): Id
    {
        $this->pdo->prepare(
            'INSERT INTO transaction (account_id, direction, amount, description, date, invoice_id) ' .
            'VALUES (:account_id, :direction, :amount, :description, :date, :invoice_id)'
        )->execute([
            'account_id' => $transaction->accountId->getInt(),
            'direction' => $transaction->direction->value,
            'amount' => $transaction->amount->amountCents,
            'description' => $transaction->description,
            'date' => $transaction->date->format('Y-m-d'),
            'invoice_id' => $transaction->invoiceId?->getInt(),
        ]);

        return new Id((int) $this->pdo->lastInsertId());
    }

    public function findByAccount(Id $accountId, TransactionDirection $direction): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM transaction WHERE account_id = :account_id AND direction = :direction ORDER BY id'
        );
        $stmt->execute([
            'account_id' => $accountId->getInt(),
            'direction' => $direction->value,
        ]);

        return array_map($this->toTransaction(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function toTransaction(array $row): Transaction
    {
        return new Transaction(
            new Id((int) $row['id']),
            new Id((int) $row['account_id']),
            TransactionDirection::from($row['direction']),
            new Money((int) $row['amount']),
            $row['description'],
            new \DateTime($row['date']),
            $row['invoice_id'] === null ? null : new Id((int) $row['invoice_id']),
        );
    }
}
