<?php

namespace App\Application\UseCase\ReceiveInvoice;

use App\Domain\Entities\Expense;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceAlreadyExistsException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\ExpenseRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;

class ReceiveInvoiceUseCase
{
    public function __construct(
        private readonly TaxIdentityRepositoryInterface $taxIdentityRepository,
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly ExpenseRepositoryInterface $expenseRepository,
    ) {
    }

    public function __invoke(ReceiveInvoiceCommand $command): void
    {
        $this->guardInvoiceDoesNotYetExist($command);
        $receiver_tax_identity = $this->taxIdentityRepository->getByUserIdOrFail($command->user->id());
        $emitter_tax_identity = $this->getEmitterTaxIdentity($command);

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

        $expense = new Expense(
            new Id(null),
            $command->user->accountId(),
            new Money($command->amount),
            $command->description,
            new \DateTime($command->date),
            $invoice_id,
        );
        $this->expenseRepository->save($expense);
    }

    private function guardInvoiceDoesNotYetExist(ReceiveInvoiceCommand $command): void
    {
        $invoiceNumber = new InvoiceNumber($command->invoice_number);
        $invoice = $this->invoiceAggregateRepository->findByEmitterTaxNumberAndInvoiceNumber(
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

    private function getEmitterTaxIdentity(ReceiveInvoiceCommand $command): TaxIdentity
    {
        $taxIdentity = $this->taxIdentityRepository->getByTaxNumber($command->provider_tax_number);
        if ($taxIdentity instanceof TaxIdentity) {
            return $taxIdentity;
        }

        $taxIdentity = new TaxIdentity(
            new Id(null),
            $command->provider_name,
            $command->provider_tax_name,
            $command->provider_tax_number,
            new Address(
                $command->provider_tax_address,
                $command->provider_tax_zip_code,
            ),
        );
        $this->taxIdentityRepository->save($taxIdentity);

        return $this->taxIdentityRepository->getByTaxNumber($command->provider_tax_number);
    }

    private function calculateTaxPercentage(ReceiveInvoiceCommand $command): Percentage
    {
        $rate = round($command->taxes / $command->amount, 2);
        return new Percentage($rate * 100);
    }
}
