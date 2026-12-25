<?php

namespace App\Application\UseCase\GetAttachment;

use App\Domain\Entities\Attachment;

class AttachmentFile
{
    public function __construct(
        public readonly Attachment $attachment,
        public readonly string $content,
    ) {
    }
}
