<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Application\Service\Timestamper;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

class InvoiceNumberGenerator
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly Timestamper $timestamper,
    ) {
    }

    public function __invoke(Id $accountId): InvoiceNumber
    {
        $timestamp = ($this->timestamper)();
        $yearSuffix = $timestamp->format('Y');

        $correlativeNumber = $this->getNextInvoiceNumber($accountId, $yearSuffix);
        $eightDigits = sprintf("%05d", $correlativeNumber);

        return new InvoiceNumber($yearSuffix . '-' . $eightDigits);
    }

    private function getNextInvoiceNumber(
        Id $accountId,
        string $yearSuffix,
    ): int {
        $lastNumber = $this->invoiceRepository->findLastEmittedNumber($accountId);

        if (null === $lastNumber || !str_starts_with($lastNumber->number, $yearSuffix . '-')) {
            return 1;
        }

        $correlativeValue = (int) substr($lastNumber->number, 5);
        return $correlativeValue + 1;
    }
}
