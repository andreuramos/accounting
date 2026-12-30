<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\EventPublisherInterface;
use App\Application\Service\InvoiceLinesFactory;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\TransactionDirection;

class EmitInvoiceUseCase
{
    public const NUMBERING_ATTEMPTS = 3;

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly TaxIdentityResolver $taxIdentityResolver,
        private readonly InvoiceNumberGenerator $invoiceNumberGenerator,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly EventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(EmitInvoiceCommand $command): InvoiceNumber
    {
        $emitterTaxIdentity = $this->taxIdentityResolver->forAccount($command->user->accountId());
        $receiverTaxIdentity = $this->taxIdentityResolver->forBusiness($this->receiverBusiness($command));
        $invoiceLines = InvoiceLinesFactory::fromArrays($command->invoiceLines);
        [$invoice, $invoiceId] = $this->saveWithNextNumber(
            $command,
            $invoiceLines,
            $emitterTaxIdentity,
            $receiverTaxIdentity,
        );

        $income = new Transaction(
            new Id(null),
            $command->user->accountId(),
            TransactionDirection::Income,
            // the income is the base amount, VAT excluded, like expenses
            $invoice->baseAmount,
            "invoice " . $invoice->number,
            $command->date,
            $invoiceId,
        );
        $this->transactionRepository->save($income);

        $this->publishEvent($invoice, $command->user->accountId());

        return $invoice->number;
    }

    /** @return array{FullInvoice, Id} */
    private function saveWithNextNumber(
        EmitInvoiceCommand $command,
        array $invoiceLines,
        TaxIdentity $emitterTaxIdentity,
        TaxIdentity $receiverTaxIdentity,
        int $attemptsLeft = self::NUMBERING_ATTEMPTS,
    ): array {
        $invoice = new FullInvoice(
            new Id(null),
            ($this->invoiceNumberGenerator)($command->user->accountId()),
            $emitterTaxIdentity,
            $receiverTaxIdentity,
            $command->date,
            $invoiceLines,
        );

        try {
            return [$invoice, $this->invoiceRepository->save($invoice)];
        } catch (InvoiceNumberAlreadyTakenException $exception) {
            if (1 === $attemptsLeft) {
                throw $exception;
            }

            return $this->saveWithNextNumber(
                $command,
                $invoiceLines,
                $emitterTaxIdentity,
                $receiverTaxIdentity,
                $attemptsLeft - 1,
            );
        }
    }

    private function receiverBusiness(EmitInvoiceCommand $command): Business
    {
        return new Business(
            new Id(null),
            $command->user->accountId(),
            $command->customerName,
            new TaxIdentity(
                new Id(null),
                $command->customerTaxName,
                $command->customerTaxNumber,
                new Address($command->customerTaxAddress, $command->customerTaxZipCode),
            ),
            $command->customerLanguage,
        );
    }

    private function publishEvent(FullInvoice $invoice, Id $accountId): void
    {
        $event = new InvoiceEmittedEvent($accountId, date_create(), $invoice->number);

        $this->eventPublisher->publish($event);
    }
}
