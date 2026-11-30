<?php

namespace App\Infrastructure\Service;

class DatabaseUnreachableException extends \RuntimeException
{
    public function __construct(\PDOException $previous)
    {
        parent::__construct("Database unreachable: " . $previous->getMessage(), 0, $previous);
    }
}
