<?php

namespace App\Application\UseCase\DeleteAccountLogo;

use App\Domain\Service\FileDeleterInterface;

class DeleteAccountLogoUseCase
{
    public function __construct(
        private readonly FileDeleterInterface $fileDeleter,
    ) {
    }

    public function __invoke(DeleteAccountLogoCommand $command): void
    {
        ($this->fileDeleter)($command->accountId . '-logo');
    }
}
