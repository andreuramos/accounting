<?php

namespace App\Infrastructure\Service;

use App\Domain\Service\FileSaverInterface;

class LocalFileSaver implements FileSaverInterface
{
    public function __construct(
        private readonly string $basepath
    ) {
    }

    public function __invoke(string $content, string $filename): string
    {
        $path = $this->basepath . $filename;
        if (false === @file_put_contents($path, $content)) {
            throw new \RuntimeException("Could not save the file $path");
        }

        return $path;
    }
}
