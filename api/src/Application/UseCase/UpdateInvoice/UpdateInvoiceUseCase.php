<?php

namespace App\Application\UseCase\UpdateInvoice;

use App\Application\DTO\ExposableInvoice;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\InvoiceNumber;

class UpdateInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    /**
     * @throws InvoiceNotFoundException when the account has no invoice with that number
     * @throws InvalidArgumentException when it would be paid before its date
     */
    public function __invoke(UpdateInvoiceCommand $command): array
    {
        $invoice = $this->invoiceRepository->findByAccountIdAndNumber(
            $command->accountId,
            new InvoiceNumber($command->invoiceNumber),
        );
        null === $command->paidOn ? $invoice->markUnpaid() : $invoice->markPaidOn($command->paidOn);

        $this->invoiceRepository->save($invoice);

        return ExposableInvoice::withLines(
            $invoice,
            $this->businessRepository->findByTaxIdentityId($command->accountId, $invoice->receiver->id),
            $this->transactionRepository->findByInvoiceIds($command->accountId, [$invoice->id])[$invoice->id->getInt()]
                ?? null,
        );
    }
}
