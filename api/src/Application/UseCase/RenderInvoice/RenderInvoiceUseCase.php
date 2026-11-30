<?php

namespace App\Application\UseCase\RenderInvoice;

use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileSaverInterface;
use App\Domain\Service\InvoicePdfFileName;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

class RenderInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
        private readonly InvoiceRendererInterface $invoiceRenderer,
        private readonly FileSaverInterface $fileSaver,
    ) {
    }

    public function __invoke(RenderInvoiceCommand $command): void
    {
        $invoice = $this->invoiceRepository->findByAccountIdAndNumber(
            new Id($command->accountId),
            new InvoiceNumber($command->invoiceNumber),
        );

        $renderedInvoiceContent = ($this->invoiceRenderer)($invoice);

        $invoiceFileName = InvoicePdfFileName::for(
            new Id($command->accountId),
            new InvoiceNumber($command->invoiceNumber),
        );
        ($this->fileSaver)($renderedInvoiceContent, $invoiceFileName);
    }
}
