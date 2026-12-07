<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Application\Service\Timestamper;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\InvoiceNumber;

class InvoiceNumberGenerator
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly Timestamper $timestamper,
    ) {
    }

    public function __invoke(TaxIdentity $taxIdentity): InvoiceNumber
    {
        $timestamp = ($this->timestamper)();
        $yearSuffix = $timestamp->format('Y');

        $correlativeNumber = $this->getNextInvoiceNumber($taxIdentity, $yearSuffix);
        $eightDigits = sprintf("%05d", $correlativeNumber);

        return new InvoiceNumber($yearSuffix . '-' . $eightDigits);
    }

    private function getNextInvoiceNumber(
        TaxIdentity $taxIdentity,
        string $yearSuffix,
    ): int {
        $lastInvoice = $this->invoiceAggregateRepository->findLastEmittedByTaxIdentity($taxIdentity);

        if (null === $lastInvoice || !str_starts_with($lastInvoice->invoiceNumber->number, $yearSuffix . '-')) {
            return 1;
        }

        $correlativeValue = (int) substr($lastInvoice->invoiceNumber->number, 5);
        return $correlativeValue + 1;
    }
}
