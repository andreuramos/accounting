<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id;

class AttachmentNotFoundException extends \Exception
{
    public function __construct(Id $attachmentId)
    {
        parent::__construct("Attachment $attachmentId not found");
    }
}
