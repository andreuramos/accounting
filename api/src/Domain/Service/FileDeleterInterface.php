<?php

namespace App\Domain\Service;

interface FileDeleterInterface
{
    public function __invoke(string $filename): void;
}
