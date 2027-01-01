<?php

namespace App\Application\UseCase\ReceiveInvoice;

use App\Application\Service\InvoiceLinesFactory;
use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\UnitOfWorkInterface;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\InvoiceAlreadyExistsException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\TransactionDirection;

class ReceiveInvoiceUseCase
{
    public function __construct(
        private readonly TaxIdentityResolver $taxIdentityResolver,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly UnitOfWorkInterface $unitOfWork,
    ) {
    }

    /** @return Id of the expense of the invoice */
    public function __invoke(ReceiveInvoiceCommand $command): Id
    {
        $this->guardInvoiceDoesNotYetExist($command);

        return $this->unitOfWork->run(fn () => $this->saveInvoiceAndExpense($command));
    }

    private function saveInvoiceAndExpense(ReceiveInvoiceCommand $command): Id
    {
        $receiver_tax_identity = $this->taxIdentityResolver->forAccount($command->user->accountId());
        $emitter_tax_identity = $this->taxIdentityResolver->forBusiness($this->emitterBusiness($command));

        $invoice = new FullInvoice(
            new Id(null),
            new InvoiceNumber($command->invoice_number),
            $emitter_tax_identity,
            $receiver_tax_identity,
            new \DateTime($command->date),
            InvoiceLinesFactory::fromArrays($command->lines),
            $command->paid_on,
        );
        try {
            $invoice_id = $this->invoiceRepository->save($invoice);
        } catch (InvoiceNumberAlreadyTakenException) {
            throw new InvoiceAlreadyExistsException($command->provider_tax_number, $invoice->number);
        }

        $expense = new Transaction(
            new Id(null),
            $command->user->accountId(),
            TransactionDirection::Expense,
            $invoice->baseAmount,
            $command->concept,
            new \DateTime($command->date),
            $invoice_id,
            category: $command->category,
            deductibility: $command->deductibility,
        );
        return $this->transactionRepository->save($expense);
    }

    private function guardInvoiceDoesNotYetExist(ReceiveInvoiceCommand $command): void
    {
        $invoiceNumber = new InvoiceNumber($command->invoice_number);
        $invoice = $this->invoiceRepository->findByEmitterTaxNumberAndInvoiceNumber(
            $command->user->accountId(),
            $command->provider_tax_number,
            $invoiceNumber,
        );

        if (null !== $invoice) {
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
}
