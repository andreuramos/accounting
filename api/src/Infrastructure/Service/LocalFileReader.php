<?php

namespace App\Infrastructure\Service;

use App\Domain\Service\FileReaderInterface;

class LocalFileReader implements FileReaderInterface
{
    public function __construct(
        private readonly string $basepath
    ) {
    }

    public function __invoke(string $filename): ?string
    {
        $path = $this->basepath . basename($filename);
        if (!is_file($path)) {
            return null;
        }

        $content = file_get_contents($path);

        return false === $content ? null : $content;
    }
}
