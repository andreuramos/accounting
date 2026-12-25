<?php

namespace App\Domain\Repository;

use App\Domain\Entities\Attachment;
use App\Domain\ValueObject\Id;

interface AttachmentRepositoryInterface
{
    public function save(Attachment $attachment): Id;

    public function findById(Id $accountId, Id $transactionId, Id $attachmentId): ?Attachment;

    /** @return Attachment[] in the order they were uploaded */
    public function findByTransaction(Id $accountId, Id $transactionId): array;

    public function delete(Attachment $attachment): void;
}
