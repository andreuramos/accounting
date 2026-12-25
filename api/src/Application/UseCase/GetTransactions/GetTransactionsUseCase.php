<?php

namespace App\Application\UseCase\GetTransactions;

use App\Application\DTO\ExposableTransaction;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;

class GetTransactionsUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly AttachmentRepositoryInterface $attachmentRepository,
    ) {
    }

    public function __invoke(GetTransactionsCommand $command): array
    {
        $transactions = $this->transactionRepository->findByAccount(
            $command->accountId,
            $command->direction,
            $command->from,
            $command->to,
        );
        $attachmentCounts = $this->attachmentRepository->countByTransactions(
            $command->accountId,
            array_map(fn (Transaction $transaction) => $transaction->id, $transactions),
        );

        return array_map(
            fn (Transaction $transaction) => [
                ...ExposableTransaction::from($transaction),
                'attachment_count' => $attachmentCounts[$transaction->id->getInt()] ?? 0,
            ],
            $transactions,
        );
    }
}
