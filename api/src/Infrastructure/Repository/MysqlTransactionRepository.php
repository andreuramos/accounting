<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;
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
            'SELECT transaction.*, invoice.number AS invoice_number, invoice.paid_on AS invoice_paid_on, ' .
            'business.name AS counterparty_name ' .
            'FROM transaction ' .
            // left joins: some transactions have no invoice, and some old ones point to a deleted one
            'LEFT JOIN invoice ON invoice.id = transaction.invoice_id ' .
            'LEFT JOIN tax_identity AS counterparty ON counterparty.id = ' .
            "IF(transaction.direction = 'expense', invoice.emitter_id, invoice.receiver_id) " .
            'LEFT JOIN business ON business.id = counterparty.business_id ' .
            'WHERE transaction.account_id = :account_id AND transaction.direction = :direction ' .
            'ORDER BY transaction.date DESC, transaction.id DESC'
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
            $row['invoice_number'] === null ? null : $this->toInvoice($row),
        );
    }

    private function toInvoice(array $row): TransactionInvoice
    {
        return new TransactionInvoice(
            new InvoiceNumber($row['invoice_number']),
            $row['counterparty_name'],
            $row['invoice_paid_on'] === null ? null : new \DateTime($row['invoice_paid_on']),
        );
    }
}
