<?php

namespace App\Domain\Exception;

class LogoTooLargeException extends \Exception
{
    public function __construct(int $maxBytes)
    {
        parent::__construct('logo: must be at most ' . intdiv($maxBytes, 1024 * 1024) . ' MB');
    }
}
