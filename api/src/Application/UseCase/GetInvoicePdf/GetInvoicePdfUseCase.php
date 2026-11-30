<?php

namespace App\Application\UseCase\GetInvoicePdf;

use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\InvoicePdfNotReadyException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\Service\InvoicePdfFileName;
use App\Domain\ValueObject\InvoiceNumber;

class GetInvoicePdfUseCase
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
        private readonly FileReaderInterface $fileReader,
    ) {
    }

    /**
     * @throws InvoiceNotFoundException when the account has no invoice with that number
     * @throws InvoicePdfNotReadyException when the worker has not rendered it yet
     */
    public function __invoke(GetInvoicePdfCommand $command): string
    {
        $invoiceNumber = new InvoiceNumber($command->invoiceNumber);
        // fails if the invoice does not belong to the account
        $this->invoiceRepository->findByAccountIdAndNumber($command->accountId, $invoiceNumber);

        $content = ($this->fileReader)(InvoicePdfFileName::for($command->accountId, $invoiceNumber));
        if (null === $content) {
            throw new InvoicePdfNotReadyException($command->invoiceNumber);
        }

        return $content;
    }
}
