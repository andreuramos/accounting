<?php

namespace App\Application\UseCase\RenderInvoice;

use App\Domain\Entities\Account;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\Service\FileSaverInterface;
use App\Domain\Service\InvoicePdfFileName;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\Logo;

class RenderInvoiceUseCase
{
    public function __construct(
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
        private readonly InvoiceRendererInterface $invoiceRenderer,
        private readonly FileSaverInterface $fileSaver,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly FileReaderInterface $fileReader,
        private readonly BusinessRepositoryInterface $businessRepository,
    ) {
    }

    public function __invoke(RenderInvoiceCommand $command): void
    {
        $invoice = $this->invoiceRepository->findByAccountIdAndNumber(
            new Id($command->accountId),
            new InvoiceNumber($command->invoiceNumber),
        );

        $account = $this->accountRepository->getByIdOrFail(new Id($command->accountId));

        $logoContent = ($this->fileReader)($account->id . '-logo');
        $logo = null === $logoContent ? null : new Logo($logoContent);

        $renderedInvoiceContent = ($this->invoiceRenderer)(
            $invoice,
            $this->languageFor($invoice, $account),
            $account->iban,
            $logo,
        );

        $invoiceFileName = InvoicePdfFileName::for(
            new Id($command->accountId),
            new InvoiceNumber($command->invoiceNumber),
        );
        ($this->fileSaver)($renderedInvoiceContent, $invoiceFileName);
    }

    private function languageFor(InvoiceAggregate $invoice, Account $account): Language
    {
        $customer = $this->businessRepository->findByTaxIdentityId($account->id, $invoice->receiverTaxIdentity()->id);

        return $customer?->language ?? $account->defaultLanguage;
    }
}
