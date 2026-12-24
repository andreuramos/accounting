<?php

namespace App\Domain\Repository;

use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

interface InvoiceAggregateRepositoryInterface
{
    public function save(InvoiceAggregate $invoiceAggregate): Id;

    public function findByAccountIdAndNumber(Id $accountId, InvoiceNumber $invoiceNumber): InvoiceAggregate;

    public function findById(Id $accountId, Id $invoiceId): ?InvoiceAggregate;

    public function findByEmitterTaxNumberAndInvoiceNumber(
        Id $accountId,
        string $emitterTaxId,
        InvoiceNumber $invoiceNumber
    ): ?InvoiceAggregate;

    public function findLastEmittedByAccount(Id $accountId): ?Invoice;

    public function getByCriteria(InvoiceCriteria $criteria): array;
}
