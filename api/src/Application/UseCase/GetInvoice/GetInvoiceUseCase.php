<?php

namespace App\Application\UseCase\GetInvoice;

use App\Application\DTO\ExposableInvoice;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\InvoiceNumber;

class GetInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    /**
     * @throws InvoiceNotFoundException when the account has no invoice with that number
     */
    public function __invoke(GetInvoiceCommand $command): array
    {
        $invoice = $this->invoiceRepository->findByAccountIdAndNumber(
            $command->accountId,
            new InvoiceNumber($command->invoiceNumber),
        );

        return ExposableInvoice::withLines(
            $invoice,
            $this->businessRepository->findByTaxIdentityId($command->accountId, $invoice->receiver->id),
            $this->transactionRepository->findByInvoiceIds($command->accountId, [$invoice->id])[$invoice->id->getInt()]
                ?? null,
        );
    }
}
