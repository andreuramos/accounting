<?php

namespace App\Domain\Service;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

/**
 * Name under which an invoice's rendered PDF is stored.
 */
class InvoicePdfFileName
{
    public static function for(Id $accountId, InvoiceNumber $invoiceNumber): string
    {
        return $accountId->getInt() . "-" . $invoiceNumber->number . ".pdf";
    }
}
