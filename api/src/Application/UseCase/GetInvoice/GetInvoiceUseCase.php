<?php

namespace App\Application\UseCase\GetInvoice;

use App\Application\DTO\ExposableInvoice;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\InvoiceNumber;

class GetInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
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

        return ExposableInvoice::withLines($invoice);
    }
}
