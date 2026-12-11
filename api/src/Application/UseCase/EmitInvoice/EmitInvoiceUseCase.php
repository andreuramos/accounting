<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\EventPublisherInterface;
use App\Domain\Entities\Business;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;

class EmitInvoiceUseCase
{
    public const NUMBERING_ATTEMPTS = 3;

    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly TaxIdentityResolver $taxIdentityResolver,
        private readonly InvoiceNumberGenerator $invoiceNumberGenerator,
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly EventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(EmitInvoiceCommand $command): InvoiceNumber
    {
        $emitterTaxIdentity = $this->taxIdentityResolver->forAccount($command->user->accountId());
        $receiverTaxIdentity = $this->taxIdentityResolver->forBusiness($this->receiverBusiness($command));
        $invoiceLines = $this->buildInvoiceLines($command);
        [$invoiceAggregate, $invoiceId] = $this->saveWithNextNumber(
            $command,
            $invoiceLines,
            $emitterTaxIdentity,
            $receiverTaxIdentity,
        );
        $invoiceNumber = $invoiceAggregate->invoiceNumber();

        $income = new Transaction(
            new Id(null),
            $command->user->accountId(),
            TransactionDirection::Income,
            // the income is the base amount, VAT excluded, like expenses
            $invoiceAggregate->baseAmount(),
            "invoice " . $invoiceNumber,
            $command->date,
            $invoiceId,
        );
        $this->transactionRepository->save($income);

        $this->publishEvent($invoiceAggregate, $command->user->accountId());

        return $invoiceNumber;
    }

    /** @return array{InvoiceAggregate, Id} */
    private function saveWithNextNumber(
        EmitInvoiceCommand $command,
        array $invoiceLines,
        TaxIdentity $emitterTaxIdentity,
        TaxIdentity $receiverTaxIdentity,
        int $attemptsLeft = self::NUMBERING_ATTEMPTS,
    ): array {
        $invoiceAggregate = new InvoiceAggregate(
            new Invoice(
                new Id(null),
                ($this->invoiceNumberGenerator)($command->user->accountId()),
                $emitterTaxIdentity->id,
                $receiverTaxIdentity->id,
                $command->date,
            ),
            $invoiceLines,
            $emitterTaxIdentity,
            $receiverTaxIdentity,
        );

        try {
            return [$invoiceAggregate, $this->invoiceAggregateRepository->save($invoiceAggregate)];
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

    private function buildInvoiceLines(EmitInvoiceCommand $command): array
    {
        $invoiceLines = [];
        foreach ($command->invoiceLines as $invoiceLine) {
            $invoiceLines[] = new InvoiceLine(
                $invoiceLine['concept'],
                $invoiceLine['quantity'],
                new Money($invoiceLine['amount']),
                new Percentage($invoiceLine['vat_percent']),
                new Percentage($invoiceLine['equivalence_surcharge_percent'] ?? 0),
            );
        }

        return $invoiceLines;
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

    private function publishEvent(
        InvoiceAggregate $invoiceAggregate,
        Id $accountId,
    ): void {
        $event = new InvoiceEmittedEvent(
            $accountId,
            date_create(),
            $invoiceAggregate->invoiceNumber()
        );

        $this->eventPublisher->publish($event);
    }
}
