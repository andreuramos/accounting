<?php

namespace App\Application\UseCase\UploadAttachment;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;

class UploadAttachmentCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly TransactionDirection $direction,
        public readonly Id $transactionId,
        public readonly string $filename,
        public readonly string $content,
    ) {
    }
}
