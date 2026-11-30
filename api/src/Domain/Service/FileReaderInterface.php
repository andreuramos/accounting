<?php

namespace App\Domain\Service;

interface FileReaderInterface
{
    public function __invoke(string $filename): ?string;
}
