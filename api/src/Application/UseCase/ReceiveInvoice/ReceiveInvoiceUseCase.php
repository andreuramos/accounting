<?php

namespace App\Application\UseCase\ReceiveInvoice;

use App\Application\Service\TaxIdentityResolver;
use App\Domain\Entities\Business;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\InvoiceAlreadyExistsException;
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

class ReceiveInvoiceUseCase
{
    public function __construct(
        private readonly TaxIdentityResolver $taxIdentityResolver,
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function __invoke(ReceiveInvoiceCommand $command): void
    {
        $this->guardInvoiceDoesNotYetExist($command);
        $receiver_tax_identity = $this->taxIdentityResolver->forAccount($command->user->accountId());
        $emitter_tax_identity = $this->taxIdentityResolver->forBusiness($this->emitterBusiness($command));

        $invoice = new Invoice(
            new Id(null),
            new InvoiceNumber($command->invoice_number),
            $emitter_tax_identity->id,
            $receiver_tax_identity->id,
            new \DateTime($command->date),
            $command->paid_on,
        );
        $invoice_line = new InvoiceLine(
            $command->description,
            1,
            new Money($command->amount),
            $this->calculateTaxPercentage($command),
        );
        $invoiceAggregate = new InvoiceAggregate(
            $invoice,
            [$invoice_line],
            $emitter_tax_identity,
            $receiver_tax_identity,
        );
        try {
            $invoice_id = $this->invoiceAggregateRepository->save($invoiceAggregate);
        } catch (InvoiceNumberAlreadyTakenException) {
            throw new InvoiceAlreadyExistsException($command->provider_tax_number, $invoice->invoiceNumber);
        }

        $expense = new Transaction(
            new Id(null),
            $command->user->accountId(),
            TransactionDirection::Expense,
            new Money($command->amount),
            $command->description,
            new \DateTime($command->date),
            $invoice_id,
        );
        $this->transactionRepository->save($expense);
    }

    private function guardInvoiceDoesNotYetExist(ReceiveInvoiceCommand $command): void
    {
        $invoiceNumber = new InvoiceNumber($command->invoice_number);
        $invoice = $this->invoiceAggregateRepository->findByEmitterTaxNumberAndInvoiceNumber(
            $command->user->accountId(),
            $command->provider_tax_number,
            $invoiceNumber,
        );

        if ($invoice instanceof InvoiceAggregate) {
            throw new InvoiceAlreadyExistsException(
                $command->provider_tax_number,
                $invoiceNumber,
            );
        }
    }

    private function emitterBusiness(ReceiveInvoiceCommand $command): Business
    {
        return new Business(
            new Id(null),
            $command->user->accountId(),
            $command->provider_name,
            new TaxIdentity(
                new Id(null),
                $command->provider_tax_name,
                $command->provider_tax_number,
                new Address($command->provider_tax_address, $command->provider_tax_zip_code),
            ),
        );
    }

    private function calculateTaxPercentage(ReceiveInvoiceCommand $command): Percentage
    {
        $rate = round($command->taxes / $command->amount, 2);
        return new Percentage($rate * 100);
    }
}
