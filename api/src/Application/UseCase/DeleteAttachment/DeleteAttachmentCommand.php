<?php

namespace App\Application\UseCase\DeleteAttachment;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

class DeleteAttachmentCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly TransactionDirection $direction,
        public readonly Id $transactionId,
        public readonly Id $attachmentId,
    ) {
    }
}
