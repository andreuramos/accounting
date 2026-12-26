<?php

namespace App\Infrastructure\Repository;

use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceDirection;
use App\Domain\ValueObject\InvoiceKind;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PDOStatement;

class MysqlInvoiceAggregateRepository implements InvoiceAggregateRepositoryInterface
{
    private const DUPLICATE_KEY_ERROR = 1062;

    // every tax identity of an invoice belongs to a business of the same account, its owner; the
    // counterparty is the side that is not the owner's own business; a simplified invoice has no
    // receiver, hence the left joins
    private const SELECT_INVOICES =
        'SELECT invoice.*, ' .
        'emitter.tax_name AS emitter_tax_name, emitter.tax_number AS emitter_tax_id, ' .
        'emitter.tax_address AS emitter_tax_address, emitter.tax_zip_code AS emitter_tax_zip_code, ' .
        'receiver.tax_name AS receiver_tax_name, receiver.tax_number AS receiver_tax_id, ' .
        'receiver.tax_address AS receiver_tax_address, receiver.tax_zip_code AS receiver_tax_zip_code, ' .
        'IF(emitter_business.id = owner.business_id, receiver_business.name, emitter_business.name) ' .
        'AS counterparty_name, ' .
        'IF(emitter_business.id = owner.business_id, receiver_business.id, emitter_business.id) ' .
        'AS counterparty_id, ' .
        'booked.id AS transaction_id, booked.description AS transaction_description ' .
        'FROM invoice ' .
        'JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id ' .
        'LEFT JOIN tax_identity AS receiver ON receiver.id = invoice.receiver_id ' .
        'JOIN business AS emitter_business ON emitter_business.id = emitter.business_id ' .
        'LEFT JOIN business AS receiver_business ON receiver_business.id = receiver.business_id ' .
        'JOIN account AS owner ON owner.id = emitter_business.account_id ' .
        'LEFT JOIN transaction AS booked ON booked.invoice_id = invoice.id ';

    public function __construct(
        private readonly \PDO $pdo
    ) {
    }

    public function save(InvoiceAggregate $invoiceAggregate): Id
    {
        $invoice = $invoiceAggregate->invoice();
        if (null !== $invoice->id->getInt()) {
            $this->updatePayment($invoice);
            return $invoice->id;
        }

        $invoiceId = $this->saveInvoice($invoice);

        $this->saveInvoiceLines($invoiceAggregate->invoiceLines(), $invoiceId);

        return $invoiceId;
    }

    private function updatePayment(Invoice $invoice): void
    {
        // the payment is all that can change: an invoice is corrected with a rectifying invoice,
        // never edited
        $stmt = $this->pdo->prepare('UPDATE invoice SET paid_on = :paid_on WHERE id = :id');
        $paidOn = $invoice->paidOn()?->format('Y-m-d');
        $stmt->bindParam(':paid_on', $paidOn);
        $id = $invoice->id->getInt();
        $stmt->bindParam(':id', $id);
        $stmt->execute();
    }

    public function findByAccountIdAndNumber(Id $accountId, InvoiceNumber $invoiceNumber): InvoiceAggregate
    {
        $stmt = $this->pdo->prepare(
            self::SELECT_INVOICES .
            'WHERE invoice.number = :number AND owner.id = :account_id AND owner.business_id = emitter_business.id'
        );

        $number = $invoiceNumber->number;
        $account = $accountId->getInt();
        $stmt->bindParam(':number', $number);
        $stmt->bindParam(':account_id', $account);

        $stmt->execute();

        $result = $stmt->fetchAll();
        if (!count($result)) {
            throw new InvoiceNotFoundException((string)$invoiceNumber);
        }

        return $this->buildAggregate($result[0]);
    }

    public function findById(Id $accountId, Id $invoiceId): ?InvoiceAggregate
    {
        $stmt = $this->pdo->prepare(self::SELECT_INVOICES . 'WHERE invoice.id = :id AND owner.id = :account_id');
        $stmt->bindValue(':id', $invoiceId->getInt());
        $stmt->bindValue(':account_id', $accountId->getInt());
        $stmt->execute();

        $result = $stmt->fetch();

        return false === $result ? null : $this->buildAggregate($result);
    }

    public function findByEmitterTaxNumberAndInvoiceNumber(
        Id $accountId,
        string $emitterTaxId,
        InvoiceNumber $invoiceNumber
    ): ?InvoiceAggregate {
        $stmt = $this->pdo->prepare(
            self::SELECT_INVOICES .
            'WHERE invoice.number = :number AND emitter.tax_number = :emitter_tax_id AND owner.id = :account_id'
        );
        $number = $invoiceNumber->number;
        $stmt->bindParam(':number', $number);
        $stmt->bindParam(':emitter_tax_id', $emitterTaxId);
        $stmt->bindValue(':account_id', $accountId->getInt());

        $stmt->execute();

        $result = $stmt->fetchAll();
        if (!count($result)) {
            return null;
        }

        return $this->buildAggregate($result[0]);
    }

    public function findLastEmittedByAccount(Id $accountId): ?Invoice
    {
        $stmt = $this->pdo->prepare(
            'SELECT invoice.* FROM invoice ' .
            'JOIN tax_identity AS emitter ON emitter.id = invoice.emitter_id ' .
            'JOIN account ON account.business_id = emitter.business_id ' .
            "WHERE account.id = :account_id AND invoice.kind = 'full' " .
            'ORDER BY invoice.number DESC LIMIT 1'
        );
        $stmt->bindValue(':account_id', $accountId->getInt());

        $stmt->execute();
        $result = $stmt->fetch();

        if (false === $result) {
            return null;
        }

        return $this->buildInvoice($result);
    }

    private function saveInvoice(Invoice $invoice): Id
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoice (kind, number, emitter_id, receiver_id, date, paid_on) ' .
            'VALUES (:kind, :number, :emitter_id, :receiver_id, :date, :paid_on)'
        );

        try {
            $stmt->execute([
                'kind' => $invoice->kind->value,
                'number' => $invoice->invoiceNumber?->number,
                'emitter_id' => $invoice->emitterTaxIdentityId->getInt(),
                'receiver_id' => $invoice->receiverTaxIdentityId?->getInt(),
                'date' => $invoice->dateTime->format('Y-m-d'),
                'paid_on' => $invoice->paidOn()?->format('Y-m-d'),
            ]);
        } catch (\PDOException $exception) {
            if (self::DUPLICATE_KEY_ERROR === ($exception->errorInfo[1] ?? null)) {
                throw new InvoiceNumberAlreadyTakenException($invoice->invoiceNumber, $exception);
            }
            throw $exception;
        }

        return new Id($this->pdo->lastInsertId());
    }

    private function saveInvoiceLines($invoiceLines, Id $invoiceId): void
    {
        $query = 'INSERT INTO invoice_line ' .
            '(invoice_id, product, amount_cents, quantity, position, vat_percent, equivalence_surcharge_percent) ' .
            'VALUES ';
        $single_line_placeholder = '(' . implode(',', array_fill(0, 7, '?')) . ')';
        $lines_placeholder = implode(',', array_fill(0, count($invoiceLines), $single_line_placeholder));
        $query .= $lines_placeholder;

        $stmt = $this->pdo->prepare($query);

        $data = [];
        /** @var InvoiceLine $line */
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

    private function buildAggregate(array $result): InvoiceAggregate
    {
        $invoice = $this->buildInvoice($result);
        [$emitter, $receiver] = $this->buildTaxIdentities($result);

        return new InvoiceAggregate(
            $invoice,
            $this->getInvoiceLines($invoice),
            $emitter,
            $receiver,
            $result['counterparty_name'],
            null === $result['counterparty_id'] ? null : new Id((int) $result['counterparty_id']),
            null === $result['transaction_id'] ? null : new Id((int) $result['transaction_id']),
            $result['transaction_description'],
        );
    }

    private function buildInvoice(mixed $result): Invoice
    {
        return new Invoice(
            new Id($result['id']),
            null === $result['number'] ? null : new InvoiceNumber($result['number']),
            new Id($result['emitter_id']),
            null === $result['receiver_id'] ? null : new Id($result['receiver_id']),
            new \DateTime($result['date']),
            null === $result['paid_on'] ? null : new \DateTime($result['paid_on']),
            InvoiceKind::from($result['kind']),
        );
    }

    private function getInvoiceLines(Invoice $invoice): array
    {
        $lines = [];
        $stmt = $this->pdo->prepare("SELECT * FROM invoice_line WHERE invoice_id = :invoice_id ORDER BY position;");
        $invoice_id = $invoice->id->getInt();
        $stmt->bindParam(':invoice_id', $invoice_id);
        $stmt->execute();
        $result = $stmt->fetchAll();

        foreach ($result as $line) {
            $lines[] = new InvoiceLine(
                $line['product'],
                $line['quantity'],
                new Money($line['amount_cents']),
                new Percentage($line['vat_percent']),
                new Percentage((float) $line['equivalence_surcharge_percent']),
            );
        }

        return $lines;
    }

    private function buildTaxIdentities(mixed $result): array
    {
        $emitter = new TaxIdentity(
            new Id($result['emitter_id']),
            $result['emitter_tax_name'],
            $result['emitter_tax_id'],
            new Address($result['emitter_tax_address'], $result['emitter_tax_zip_code']),
        );
        $receiver = null === $result['receiver_id'] ? null : new TaxIdentity(
            new Id($result['receiver_id']),
            $result['receiver_tax_name'],
            $result['receiver_tax_id'],
            new Address($result['receiver_tax_address'], $result['receiver_tax_zip_code']),
        );
        return [$emitter, $receiver];
    }

    public function getByCriteria(InvoiceCriteria $criteria): array
    {
        $query = self::SELECT_INVOICES;

        $stmt = $this->prepareStatement($criteria, $query);

        $stmt->execute();
        $results = $stmt->fetchAll();
        $invoices = [];
        foreach ($results as $result) {
            $invoices[] = $this->buildAggregate($result);
        }

        return $invoices;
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
