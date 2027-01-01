<?php

namespace App\Application\UseCase\RecordSimplifiedInvoice;

use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\UnitOfWorkInterface;
use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;

class RecordSimplifiedInvoiceUseCase
{
    public function __construct(
        private readonly TaxIdentityResolver $taxIdentityResolver,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly UnitOfWorkInterface $unitOfWork,
    ) {
    }

    /** @return Id of the income of the invoice */
    public function __invoke(RecordSimplifiedInvoiceCommand $command): Id
    {
        return $this->unitOfWork->run(fn () => $this->saveInvoiceAndIncome($command));
    }

    private function saveInvoiceAndIncome(RecordSimplifiedInvoiceCommand $command): Id
    {
        $emitterTaxIdentity = $this->taxIdentityResolver->forAccount($command->accountId);
        $invoice = new SimplifiedInvoice(
            new Id(null),
            $emitterTaxIdentity,
            $command->date,
            array_map(
                fn (array $line) => new InvoiceLine(
                    $line['concept'] ?? $command->concept,
                    1,
                    new Money($line['amount']),
                    new Percentage($line['vat_percent']),
                ),
                $command->lines,
            ),
        );
        $invoiceId = $this->invoiceRepository->save($invoice);

        return $this->transactionRepository->save(new Transaction(
            new Id(null),
            $command->accountId,
            TransactionDirection::Income,
            $invoice->baseAmount,
            $command->concept,
            $command->date,
            $invoiceId,
        ));
    }
}
