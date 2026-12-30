<?php

namespace App\Domain\Repository;

use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\Invoice;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

interface InvoiceRepositoryInterface
{
    public function save(Invoice $invoice): Id;

    /** @throws InvoiceNotFoundException when the account emitted no invoice with that number */
    public function findByAccountIdAndNumber(Id $accountId, InvoiceNumber $invoiceNumber): FullInvoice;

    public function findByEmitterTaxNumberAndInvoiceNumber(
        Id $accountId,
        string $emitterTaxId,
        InvoiceNumber $invoiceNumber
    ): ?FullInvoice;

    public function findById(Id $accountId, Id $invoiceId): ?Invoice;

    public function findLastEmittedNumber(Id $accountId): ?InvoiceNumber;

    /** @return Invoice[] */
    public function getByCriteria(InvoiceCriteria $criteria): array;
}
