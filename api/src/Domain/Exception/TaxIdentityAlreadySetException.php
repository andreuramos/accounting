<?php

namespace App\Domain\Exception;

class TaxIdentityAlreadySetException extends \Exception
{
    public function __construct()
    {
        parent::__construct("The user already has business tax data");
    }
}
