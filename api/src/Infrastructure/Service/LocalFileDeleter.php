<?php

namespace App\Infrastructure\Service;

use App\Domain\Service\FileDeleterInterface;

class LocalFileDeleter implements FileDeleterInterface
{
    public function __construct(
        private readonly string $basepath
    ) {
    }

    public function __invoke(string $filename): void
    {
        $path = $this->basepath . basename($filename);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
