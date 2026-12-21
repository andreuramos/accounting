<?php

namespace App\Application\UseCase\UpdateExpense;

use App\Application\DTO\ExposableTransaction;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;

class UpdateExpenseUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    /** @throws ExpenseNotFoundException when the account has no expense with that id */
    public function __invoke(UpdateExpenseCommand $command): array
    {
        $expense = $this->transactionRepository->findById($command->accountId, $command->expenseId);
        if (null === $expense || TransactionDirection::Expense !== $expense->direction) {
            throw new ExpenseNotFoundException($command->expenseId);
        }

        $updated = null === $command->category ? $expense : $expense->withCategory($command->category);
        $updated = null === $command->deductibility ? $updated : $updated->withDeductibility($command->deductibility);
        $this->transactionRepository->save($updated);

        return ExposableTransaction::from($updated);
    }
}
