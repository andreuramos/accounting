<?php

namespace App\Domain\Exception;

class BusinessAlreadyExistsException extends \Exception
{
    public function __construct(string $taxNumber)
    {
        parent::__construct("The account already has another business with tax number $taxNumber");
    }
}
