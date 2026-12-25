<?php

namespace App\Domain\Service;

use App\Domain\Entities\Attachment;

interface AttachmentStorageInterface
{
    public function save(Attachment $attachment, string $content): void;

    public function read(Attachment $attachment): string;

    public function delete(Attachment $attachment): void;
}
