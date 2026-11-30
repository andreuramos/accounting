<?php

namespace App\Domain\Exception;

class InvoicePdfNotReadyException extends \Exception
{
    public function __construct(string $invoiceNumber)
    {
        parent::__construct("The PDF of invoice $invoiceNumber is not generated yet");
    }
}
