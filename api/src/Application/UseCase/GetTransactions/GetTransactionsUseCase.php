<?php

namespace App\Application\UseCase\GetTransactions;

use App\Application\DTO\ExposableTransaction;
use App\Domain\Repository\TransactionRepositoryInterface;

class GetTransactionsUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
    ) {
    }

    public function __invoke(GetTransactionsCommand $command): array
    {
        return array_map(
            ExposableTransaction::from(...),
            $this->transactionRepository->findByAccount(
                $command->accountId,
                $command->direction,
                $command->from,
                $command->to,
            ),
        );
    }
}
