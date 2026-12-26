<?php

namespace App\Application\UseCase\RecordSimplifiedInvoice;

use App\Application\Service\TaxIdentityResolver;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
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
        private readonly InvoiceAggregateRepositoryInterface $invoiceAggregateRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    /** @return Id of the income of the invoice */
    public function __invoke(RecordSimplifiedInvoiceCommand $command): Id
    {
        $emitterTaxIdentity = $this->taxIdentityResolver->forAccount($command->accountId);
        $invoiceAggregate = new InvoiceAggregate(
            Invoice::simplified(new Id(null), $emitterTaxIdentity->id, $command->date),
            array_map(
                fn (array $line) => new InvoiceLine(
                    $line['concept'] ?? $command->concept,
                    1,
                    new Money($line['amount']),
                    new Percentage($line['vat_percent']),
                ),
                $command->lines,
            ),
            $emitterTaxIdentity,
            null,
        );
        $invoiceId = $this->invoiceAggregateRepository->save($invoiceAggregate);

        return $this->transactionRepository->save(new Transaction(
            new Id(null),
            $command->accountId,
            TransactionDirection::Income,
            $invoiceAggregate->baseAmount(),
            $command->concept,
            $command->date,
            $invoiceId,
        ));
    }
}
