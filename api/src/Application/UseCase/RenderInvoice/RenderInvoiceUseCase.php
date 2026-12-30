<?php

namespace App\Application\UseCase\RenderInvoice;

use App\Domain\Entities\Account;
use App\Domain\Entities\FullInvoice;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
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
        private readonly InvoiceRepositoryInterface $invoiceRepository,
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

    private function languageFor(FullInvoice $invoice, Account $account): Language
    {
        $customer = $this->businessRepository->findByTaxIdentityId($account->id, $invoice->receiver->id);

        return $customer?->language ?? $account->defaultLanguage;
    }
}
