<?php

namespace App\Application\UseCase\UpdateInvoice;

use App\Application\DTO\ExposableInvoice;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\InvoiceNumber;

class UpdateInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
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

        return ExposableInvoice::withLines($invoice);
    }
}
