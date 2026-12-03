<?php

namespace App\Application\UseCase\UploadAccountLogo;

use App\Domain\ValueObject\Id;

class UploadAccountLogoCommand
{
    public function __construct(
        public readonly Id $accountId,
        public readonly string $content,
    ) {
    }
}
