<?php

namespace App\Application\UseCase\GetAccountLogo;

use App\Domain\Service\FileReaderInterface;
use App\Domain\ValueObject\Logo;

class GetAccountLogoUseCase
{
    public function __construct(
        private readonly FileReaderInterface $fileReader,
    ) {
    }

    public function __invoke(GetAccountLogoCommand $command): ?Logo
    {
        $content = ($this->fileReader)($command->accountId . '-logo');

        return null === $content ? null : new Logo($content);
    }
}
