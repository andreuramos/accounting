<?php

namespace App\Application\UseCase\UploadAccountLogo;

use App\Domain\Service\FileSaverInterface;
use App\Domain\ValueObject\Logo;

class UploadAccountLogoUseCase
{
    public function __construct(
        private readonly FileSaverInterface $fileSaver,
    ) {
    }

    public function __invoke(UploadAccountLogoCommand $command): void
    {
        $logo = new Logo($command->content);

        ($this->fileSaver)($logo->content, $command->accountId . '-logo');
    }
}
