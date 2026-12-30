<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;
use PDO;

class MysqlTransactionRepository implements TransactionRepositoryInterface
{
    private const SELECT_WITH_INVOICE =
        'SELECT transaction.*, invoice.id AS found_invoice_id, invoice.number AS invoice_number, ' .
        'invoice.paid_on AS invoice_paid_on, ' .
        'business.name AS counterparty_name ' .
        'FROM transaction ' .
        // left joins: some transactions have no invoice, and some old ones point to a deleted one
        'LEFT JOIN invoice ON invoice.id = transaction.invoice_id ' .
        'LEFT JOIN tax_identity AS counterparty ON counterparty.id = ' .
        "IF(transaction.direction = 'expense', invoice.emitter_id, invoice.receiver_id) " .
        'LEFT JOIN business ON business.id = counterparty.business_id ';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Transaction $transaction): Id
    {
        $values = [
            'account_id' => $transaction->accountId->getInt(),
            'direction' => $transaction->direction->value,
            'amount' => $transaction->amount->amountCents,
            'description' => $transaction->description,
            'date' => $transaction->date->format('Y-m-d'),
            'invoice_id' => $transaction->invoiceId?->getInt(),
            'category' => $transaction->category?->value,
            // cast: PDO would send false as '', which MySQL refuses for an integer column
            'deductible' => null === $transaction->deductibility ? null : (int) $transaction->deductibility->deductible,
            'non_deductible_reason' => $transaction->deductibility?->nonDeductibleReason,
        ];
        if (null !== $transaction->id->getInt()) {
            $this->pdo->prepare(
                'UPDATE transaction SET direction = :direction, amount = :amount, description = :description, ' .
                'date = :date, invoice_id = :invoice_id, category = :category, deductible = :deductible, ' .
                'non_deductible_reason = :non_deductible_reason ' .
                'WHERE id = :id AND account_id = :account_id'
            )->execute($values + ['id' => $transaction->id->getInt()]);

            return $transaction->id;
        }

        $this->pdo->prepare(
            'INSERT INTO transaction (account_id, direction, amount, description, date, invoice_id, category, ' .
            'deductible, non_deductible_reason) ' .
            'VALUES (:account_id, :direction, :amount, :description, :date, :invoice_id, :category, ' .
            ':deductible, :non_deductible_reason)'
        )->execute($values);

        return new Id((int) $this->pdo->lastInsertId());
    }

    public function findById(Id $accountId, Id $transactionId): ?Transaction
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_INVOICE .
            'WHERE transaction.account_id = :account_id AND transaction.id = :id'
        );
        $stmt->execute(['account_id' => $accountId->getInt(), 'id' => $transactionId->getInt()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return false === $row ? null : $this->toTransactions([$row])[0];
    }

    public function findByInvoiceIds(Id $accountId, array $invoiceIds): array
    {
        if ([] === $invoiceIds) {
            return [];
        }
        $ids = array_map(fn (Id $id) => $id->getInt(), $invoiceIds);
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_INVOICE .
            'WHERE transaction.account_id = ? ' .
            'AND transaction.invoice_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute([$accountId->getInt(), ...$ids]);

        $transactions = [];
        foreach ($this->toTransactions($stmt->fetchAll(PDO::FETCH_ASSOC)) as $transaction) {
            $transactions[$transaction->invoiceId->getInt()] = $transaction;
        }

        return $transactions;
    }

    public function findByAccount(
        Id $accountId,
        TransactionDirection $direction,
        ?\DateTime $from = null,
        ?\DateTime $to = null,
    ): array {
        $conditions = ['transaction.account_id = :account_id', 'transaction.direction = :direction'];
        $values = ['account_id' => $accountId->getInt(), 'direction' => $direction->value];
        if (null !== $from) {
            $conditions[] = 'transaction.date >= :from';
            $values['from'] = $from->format('Y-m-d');
        }
        if (null !== $to) {
            $conditions[] = 'transaction.date <= :to';
            $values['to'] = $to->format('Y-m-d');
        }
        $stmt = $this->pdo->prepare(
            self::SELECT_WITH_INVOICE .
            'WHERE ' . implode(' AND ', $conditions) . ' ' .
            'ORDER BY transaction.date DESC, transaction.id DESC'
        );
        $stmt->execute($values);

        return $this->toTransactions($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return Transaction[] */
    private function toTransactions(array $rows): array
    {
        $invoiceIds = array_values(array_unique(array_map(
            fn (array $row) => (int) $row['invoice_id'],
            array_filter($rows, fn (array $row) => null !== $row['found_invoice_id']),
        )));
        $linesByInvoice = $this->invoiceLines($invoiceIds);

        return array_map(
            fn (array $row) => $this->toTransaction($row, $linesByInvoice[(int) $row['invoice_id']] ?? []),
            $rows,
        );
    }

    /** @return array<int, InvoiceLine[]> by invoice id */
    private function invoiceLines(array $invoiceIds): array
    {
        if ([] === $invoiceIds) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoice_line WHERE invoice_id IN (' .
            implode(',', array_fill(0, count($invoiceIds), '?')) . ') ORDER BY position'
        );
        $stmt->execute($invoiceIds);
        $lines = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $lines[(int) $line['invoice_id']][] = new InvoiceLine(
                $line['product'],
                (int) $line['quantity'],
                new Money((int) $line['amount_cents']),
                new Percentage((float) $line['vat_percent']),
                new Percentage((float) $line['equivalence_surcharge_percent']),
            );
        }

        return $lines;
    }

    /** @param InvoiceLine[] $invoiceLines */
    private function toTransaction(array $row, array $invoiceLines): Transaction
    {
        return new Transaction(
            new Id((int) $row['id']),
            new Id((int) $row['account_id']),
            TransactionDirection::from($row['direction']),
            new Money((int) $row['amount']),
            $row['description'],
            new \DateTime($row['date']),
            $row['invoice_id'] === null ? null : new Id((int) $row['invoice_id']),
            $row['found_invoice_id'] === null ? null : $this->toInvoice($row, $invoiceLines),
            $row['category'] === null ? null : ExpenseCategory::from($row['category']),
            $row['deductible'] === null
                ? null
                : new Deductibility((bool) $row['deductible'], $row['non_deductible_reason']),
        );
    }

    /** @param InvoiceLine[] $lines */
    private function toInvoice(array $row, array $lines): TransactionInvoice
    {
        $sum = fn (callable $amount) => new Money(array_sum(array_map(
            fn (InvoiceLine $line) => $amount($line)->amountCents,
            $lines,
        )));

        return new TransactionInvoice(
            $row['invoice_number'] === null ? null : new InvoiceNumber($row['invoice_number']),
            $row['counterparty_name'],
            $row['invoice_paid_on'] === null ? null : new \DateTime($row['invoice_paid_on']),
            $sum(fn (InvoiceLine $line) => $line->vatAmount()),
            $sum(fn (InvoiceLine $line) => $line->totalAmount()),
        );
    }
}
