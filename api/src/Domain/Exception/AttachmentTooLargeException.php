<?php

namespace App\Domain\Exception;

class AttachmentTooLargeException extends \Exception
{
    public function __construct(int $maxBytes)
    {
        parent::__construct('file: must be at most ' . intdiv($maxBytes, 1024 * 1024) . ' MB');
    }
}
