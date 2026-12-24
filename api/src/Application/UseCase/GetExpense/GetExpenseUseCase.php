<?php

namespace App\Application\UseCase\GetExpense;

use App\Application\DTO\ExposableInvoice;
use App\Application\DTO\ExposableTransaction;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;

class GetExpenseUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly InvoiceAggregateRepositoryInterface $invoiceRepository,
    ) {
    }

    /**
     * The expense, with the whole received invoice when it has one.
     *
     * @throws ExpenseNotFoundException when the account has no expense with that id
     */
    public function __invoke(GetExpenseCommand $command): array
    {
        $expense = $this->transactionRepository->findById($command->accountId, $command->expenseId);
        if (null === $expense || TransactionDirection::Expense !== $expense->direction) {
            throw new ExpenseNotFoundException($command->expenseId);
        }
        $invoice = null === $expense->invoiceId
            ? null
            : $this->invoiceRepository->findById($command->accountId, $expense->invoiceId);

        return array_merge(
            ExposableTransaction::from($expense),
            null === $invoice ? [] : ['invoice' => ExposableInvoice::withLines($invoice)],
        );
    }
}
