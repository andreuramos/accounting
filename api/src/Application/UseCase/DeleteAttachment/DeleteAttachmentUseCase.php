<?php

namespace App\Application\UseCase\DeleteAttachment;

use App\Domain\Exception\AttachmentNotFoundException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\Service\AttachmentStorageInterface;

class DeleteAttachmentUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly AttachmentRepositoryInterface $attachmentRepository,
        private readonly AttachmentStorageInterface $attachmentStorage,
    ) {
    }

    /**
     * @throws TransactionNotFoundException when the account has no transaction with that id and direction
     * @throws AttachmentNotFoundException when the transaction has no attachment with that id
     */
    public function __invoke(DeleteAttachmentCommand $command): void
    {
        $transaction = $this->transactionRepository->findById($command->accountId, $command->transactionId);
        if (null === $transaction || $command->direction !== $transaction->direction) {
            throw new TransactionNotFoundException($command->direction, $command->transactionId);
        }
        $attachment = $this->attachmentRepository->findById(
            $command->accountId,
            $command->transactionId,
            $command->attachmentId,
        );
        if (null === $attachment) {
            throw new AttachmentNotFoundException($command->attachmentId);
        }

        // the row first: a file left behind is only wasted space, a row without its file is broken
        $this->attachmentRepository->delete($attachment);
        $this->attachmentStorage->delete($attachment);
    }
}
