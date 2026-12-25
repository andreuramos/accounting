<?php

namespace App\Application\UseCase\UploadAttachment;

use App\Application\DTO\ExposableAttachment;
use App\Domain\Entities\Attachment;
use App\Domain\Exception\AttachmentTooLargeException;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\Service\AttachmentStorageInterface;

class UploadAttachmentUseCase
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly AttachmentRepositoryInterface $attachmentRepository,
        private readonly AttachmentStorageInterface $attachmentStorage,
    ) {
    }

    /**
     * @throws TransactionNotFoundException when the account has no transaction with that id and direction
     * @throws AttachmentTooLargeException
     * @throws InvalidArgumentException when it is not a PDF, JPEG, PNG or HEIC file
     */
    public function __invoke(UploadAttachmentCommand $command): array
    {
        $transaction = $this->transactionRepository->findById($command->accountId, $command->transactionId);
        if (null === $transaction || $command->direction !== $transaction->direction) {
            throw new TransactionNotFoundException($command->direction, $command->transactionId);
        }
        $attachment = Attachment::upload(
            $command->accountId,
            $command->transactionId,
            $command->filename,
            $command->content,
        );
        $attachment = $attachment->withId($this->attachmentRepository->save($attachment));
        try {
            $this->attachmentStorage->save($attachment, $command->content);
        } catch (\Throwable $exception) {
            // no database transaction to roll back yet: an attachment without its file could never be opened
            $this->attachmentRepository->delete($attachment);
            throw $exception;
        }

        return ExposableAttachment::from($attachment);
    }
}
