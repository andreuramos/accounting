<?php

namespace App\Domain\Exception;

use Throwable;

class TaxIdentityNotFoundException extends \Exception
{
    public function __construct($id = null, int $code = 0, ?Throwable $previous = null)
    {
        $message = "Tax identity not found with id: " . $id;
        parent::__construct($message, $code, $previous);
    }
}
