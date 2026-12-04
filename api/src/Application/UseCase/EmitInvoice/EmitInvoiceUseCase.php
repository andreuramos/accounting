<?php

namespace App\Application\UseCase\EmitInvoice;

use App\Application\Service\EventPublisherInterface;
use App\Domain\Entities\Business;
use App\Domain\Entities\Income;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\IncomeRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;

class EmitInvoiceUseCase
{
    public const NUMBERING_ATTEMPTS = 3;

    public function __construct(
        private readonly IncomeRepositoryInterface $incomeRepository,
        private readonly BusinessRepositoryInterface $businessRepository,
        private readonly InvoiceNumberGenerator $invoiceNumberGenerator,
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly EventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(EmitInvoiceCommand $command): InvoiceNumber
    {
        $receiverBusiness = $this->getOrCreateReceiverBusiness($command);
        $emitterBusiness = $this->businessRepository->getByUserIdOrFail($command->user->id());
        $invoiceLines = $this->buildInvoiceLines($command);
        [$invoiceAggregate, $invoiceId] = $this->saveWithNextNumber(
            $command,
            $invoiceLines,
            $emitterBusiness,
            $receiverBusiness,
        );
        $invoiceNumber = $invoiceAggregate->invoiceNumber();

        $income = new Income(
            new Id(null),
            $command->user->accountId(),
            // the income is the base amount, VAT excluded, like expenses
            $invoiceAggregate->baseAmount(),
            "invoice " . $invoiceNumber,
            $command->date,
            $invoiceId,
        );
        $this->incomeRepository->save($income);

        $this->publishEvent($invoiceAggregate, $command->user->accountId());

        return $invoiceNumber;
    }

    /** @return array{InvoiceAggregate, Id} */
    private function saveWithNextNumber(
        EmitInvoiceCommand $command,
        array $invoiceLines,
        Business $emitterBusiness,
        Business $receiverBusiness,
        int $attemptsLeft = self::NUMBERING_ATTEMPTS,
    ): array {
        $invoiceAggregate = new InvoiceAggregate(
            new Invoice(
                new Id(null),
                ($this->invoiceNumberGenerator)($emitterBusiness),
                $emitterBusiness->id,
                $receiverBusiness->id,
                $command->date,
            ),
            $invoiceLines,
            $emitterBusiness,
            $receiverBusiness,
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
                $emitterBusiness,
                $receiverBusiness,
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

    private function getOrCreateReceiverBusiness(EmitInvoiceCommand $command): Business
    {
        $business = $this->businessRepository->getByTaxNumber($command->customerTaxNumber);
        if (null !== $business) {
            return $business;
        }

        $business = new Business(
            new Id(null),
            $command->customerName,
            $command->customerTaxName,
            $command->customerTaxNumber,
            new Address(
                $command->customerTaxAddress,
                $command->customerTaxZipCode
            )
        );
        $this->businessRepository->save($business);
        return $this->businessRepository->getByTaxNumber(
            $command->customerTaxNumber,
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
