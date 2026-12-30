<?php

namespace App\Infrastructure\Repository;

use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceDirection;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PDOStatement;

class MysqlInvoiceRepository implements InvoiceRepositoryInterface
{
    private const DUPLICATE_KEY_ERROR = 1062;

    // every tax identity of an invoice belongs to a business of the same account, its owner; a
    // simplified invoice has no receiver, hence the left joins
    private const SELECT_INVOICES =
        'SELECT invoice.*, ' .
        'emitter.tax_name AS emitter_tax_name, emitter.tax_number AS emitter_tax_id, ' .
        'emitter.tax_address AS emitter_tax_address, emitter.tax_zip_code AS emitter_tax_zip_code, ' .
        'receiver.tax_name AS receiver_tax_name, receiver.tax_number AS receiver_tax_id, ' .
        'receiver.tax_address AS receiver_tax_address, receiver.tax_zip_code AS receiver_tax_zip_code ' .
        'FROM invoice ' .
        'JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id ' .
        'LEFT JOIN tax_identity AS receiver ON receiver.id = invoice.receiver_id ' .
        'JOIN business AS emitter_business ON emitter_business.id = emitter.business_id ' .
        'LEFT JOIN business AS receiver_business ON receiver_business.id = receiver.business_id ' .
        'JOIN account AS owner ON owner.id = emitter_business.account_id ';

    public function __construct(
        private readonly \PDO $pdo
    ) {
    }

    public function save(Invoice $invoice): Id
    {
        if (null !== $invoice->id->getInt()) {
            $this->updatePayment($invoice);
            return $invoice->id;
        }

        $invoiceId = $this->saveInvoice($invoice);

        $this->saveInvoiceLines($invoice->lines, $invoiceId);

        return $invoiceId;
    }

    private function updatePayment(Invoice $invoice): void
    {
        // the payment is all that can change: an invoice is corrected with a rectifying invoice,
        // never edited
        $stmt = $this->pdo->prepare('UPDATE invoice SET paid_on = :paid_on WHERE id = :id');
        $stmt->execute([
            'paid_on' => $invoice->paidOn()?->format('Y-m-d'),
            'id' => $invoice->id->getInt(),
        ]);
    }

    public function findByAccountIdAndNumber(Id $accountId, InvoiceNumber $invoiceNumber): FullInvoice
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_INVOICES .
            'WHERE invoice.number = :number AND owner.id = :account_id AND owner.business_id = emitter_business.id'
        );
        $stmt->execute(['number' => $invoiceNumber->number, 'account_id' => $accountId->getInt()]);

        $result = $stmt->fetch();
        if (false === $result) {
            throw new InvoiceNotFoundException((string)$invoiceNumber);
        }

        return $this->buildInvoice($result);
    }

    public function findById(Id $accountId, Id $invoiceId): ?Invoice
    {
        $stmt = $this->pdo->prepare(self::SELECT_INVOICES . 'WHERE invoice.id = :id AND owner.id = :account_id');
        $stmt->execute(['id' => $invoiceId->getInt(), 'account_id' => $accountId->getInt()]);

        $result = $stmt->fetch();

        return false === $result ? null : $this->buildInvoice($result);
    }

    public function findByEmitterTaxNumberAndInvoiceNumber(
        Id $accountId,
        string $emitterTaxId,
        InvoiceNumber $invoiceNumber
    ): ?FullInvoice {
        $stmt = $this->pdo->prepare(
            self::SELECT_INVOICES .
            'WHERE invoice.number = :number AND emitter.tax_number = :emitter_tax_id AND owner.id = :account_id'
        );
        $stmt->execute([
            'number' => $invoiceNumber->number,
            'emitter_tax_id' => $emitterTaxId,
            'account_id' => $accountId->getInt(),
        ]);

        $result = $stmt->fetch();

        return false === $result ? null : $this->buildInvoice($result);
    }

    public function findLastEmittedNumber(Id $accountId): ?InvoiceNumber
    {
        $stmt = $this->pdo->prepare(
            'SELECT invoice.number FROM invoice ' .
            'JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id ' .
            'JOIN account ON account.business_id = emitter.business_id ' .
            "WHERE account.id = :account_id AND invoice.kind = 'full' " .
            'ORDER BY invoice.number DESC LIMIT 1'
        );
        $stmt->execute(['account_id' => $accountId->getInt()]);

        $number = $stmt->fetchColumn();

        return false === $number ? null : new InvoiceNumber($number);
    }

    public function getByCriteria(InvoiceCriteria $criteria): array
    {
        $stmt = $this->prepareStatement($criteria, self::SELECT_INVOICES);
        $stmt->execute();

        return array_map($this->buildInvoice(...), $stmt->fetchAll());
    }

    private function saveInvoice(Invoice $invoice): Id
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoice (kind, number, emitter_id, receiver_id, date, paid_on) ' .
            'VALUES (:kind, :number, :emitter_id, :receiver_id, :date, :paid_on)'
        );
        $isFull = $invoice instanceof FullInvoice;

        try {
            $stmt->execute([
                'kind' => $invoice->kind()->value,
                'number' => $isFull ? $invoice->number->number : null,
                'emitter_id' => $invoice->emitter->id->getInt(),
                'receiver_id' => $isFull ? $invoice->receiver->id->getInt() : null,
                'date' => $invoice->date->format('Y-m-d'),
                'paid_on' => $invoice->paidOn()?->format('Y-m-d'),
            ]);
        } catch (\PDOException $exception) {
            if ($isFull && self::DUPLICATE_KEY_ERROR === ($exception->errorInfo[1] ?? null)) {
                throw new InvoiceNumberAlreadyTakenException($invoice->number, $exception);
            }
            throw $exception;
        }

        return new Id($this->pdo->lastInsertId());
    }

    /** @param InvoiceLine[] $invoiceLines */
    private function saveInvoiceLines(array $invoiceLines, Id $invoiceId): void
    {
        $query = 'INSERT INTO invoice_line ' .
            '(invoice_id, product, amount_cents, quantity, position, vat_percent, equivalence_surcharge_percent) ' .
            'VALUES ';
        $single_line_placeholder = '(' . implode(',', array_fill(0, 7, '?')) . ')';
        $lines_placeholder = implode(',', array_fill(0, count($invoiceLines), $single_line_placeholder));
        $query .= $lines_placeholder;

        $stmt = $this->pdo->prepare($query);

        $data = [];
        foreach ($invoiceLines as $position => $line) {
            array_push(
                $data,
                $invoiceId->getInt(),
                $line->product,
                $line->amount->amountCents,
                $line->quantity,
                $position,
                $line->vat_percentage->value,
                $line->equivalence_surcharge_percentage->value,
            );
        }

        $stmt->execute($data);
    }

    private function buildInvoice(array $result): Invoice
    {
        $id = new Id($result['id']);
        $emitter = new TaxIdentity(
            new Id($result['emitter_id']),
            $result['emitter_tax_name'],
            $result['emitter_tax_id'],
            new Address($result['emitter_tax_address'], $result['emitter_tax_zip_code']),
        );
        $date = new \DateTime($result['date']);
        $lines = $this->getInvoiceLines($id);

        return match (InvoiceKind::from($result['kind'])) {
            InvoiceKind::Simplified => new SimplifiedInvoice($id, $emitter, $date, $lines),
            InvoiceKind::Full => new FullInvoice(
                $id,
                new InvoiceNumber($result['number']),
                $emitter,
                new TaxIdentity(
                    new Id($result['receiver_id']),
                    $result['receiver_tax_name'],
                    $result['receiver_tax_id'],
                    new Address($result['receiver_tax_address'], $result['receiver_tax_zip_code']),
                ),
                $date,
                $lines,
                null === $result['paid_on'] ? null : new \DateTime($result['paid_on']),
            ),
        };
    }

    /** @return InvoiceLine[] */
    private function getInvoiceLines(Id $invoiceId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM invoice_line WHERE invoice_id = :invoice_id ORDER BY position');
        $stmt->execute(['invoice_id' => $invoiceId->getInt()]);

        return array_map(
            fn (array $line) => new InvoiceLine(
                $line['product'],
                $line['quantity'],
                new Money($line['amount_cents']),
                new Percentage($line['vat_percent']),
                new Percentage((float) $line['equivalence_surcharge_percent']),
            ),
            $stmt->fetchAll(),
        );
    }

    private function prepareStatement(InvoiceCriteria $criteria, string $query): PDOStatement
    {
        $filters = [];
        if ($criteria->accountId() !== null) {
            $filters[] = 'owner.id = :account_id ';
        }
        if ($criteria->emitterTaxNumber() !== null) {
            $filters[] = 'emitter.tax_number = :emitter_tax_id ';
        }
        if ($criteria->receiverTaxNumber() !== null) {
            $filters[] = 'receiver.tax_number = :receiver_tax_id ';
        }
        if ($criteria->fromDate() !== null) {
            $filters[] = 'invoice.date >= :from_date ';
        }
        if ($criteria->paid() !== null) {
            $filters[] = $criteria->paid() ? 'invoice.paid_on IS NOT NULL ' : 'invoice.paid_on IS NULL ';
        }
        if ($criteria->direction() !== null) {
            $filters[] = match ($criteria->direction()) {
                InvoiceDirection::Emitted => 'emitter_business.id = owner.business_id ',
                InvoiceDirection::Received => 'receiver_business.id = owner.business_id ',
            };
        }
        if ($criteria->toDate() !== null) {
            $filters[] = 'invoice.date <= :to_date ';
        }

        if (count($filters)) {
            $query .= ' WHERE ' . implode(' AND ', $filters);
        }

        $stmt = $this->pdo->prepare($query);

        if ($criteria->accountId() !== null) {
            $account_id = $criteria->accountId()->getInt();
            $stmt->bindParam(':account_id', $account_id);
        }
        if ($criteria->emitterTaxNumber() !== null) {
            $emitter_taxnumber = $criteria->emitterTaxNumber();
            $stmt->bindParam(':emitter_tax_id', $emitter_taxnumber);
        }
        if ($criteria->receiverTaxNumber() !== null) {
            $receiver_taxnumber = $criteria->receiverTaxNumber();
            $stmt->bindParam(':receiver_tax_id', $receiver_taxnumber);
        }
        if ($criteria->fromDate() !== null) {
            $from_date = date_format($criteria->fromDate(), "Y-m-d");
            $stmt->bindParam(':from_date', $from_date);
        }
        if ($criteria->toDate() !== null) {
            $to_date = date_format($criteria->toDate(), "Y-m-d");
            $stmt->bindParam(':to_date', $to_date);
        }

        return $stmt;
    }
}
