<?php

namespace App\Domain\Exception;

use App\Domain\ValueObject\InvoiceNumber;

class InvoiceNumberAlreadyTakenException extends \Exception
{
    public function __construct(InvoiceNumber $invoiceNumber, ?\Throwable $previous = null)
    {
        parent::__construct("The emitter already has an invoice numbered $invoiceNumber", 0, $previous);
    }
}
