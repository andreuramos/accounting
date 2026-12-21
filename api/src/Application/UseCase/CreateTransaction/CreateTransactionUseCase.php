<?php

namespace App\Application\UseCase\CreateTransaction;

use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;

class CreateTransactionUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function __invoke(CreateTransactionCommand $command): Id
    {
        return $this->transactionRepository->save(new Transaction(
            new Id(null),
            $command->accountId,
            $command->direction,
            new Money($command->amountCents),
            $command->description,
            new \DateTime($command->date),
            category: $command->category,
            deductibility: $command->deductibility,
        ));
    }
}
