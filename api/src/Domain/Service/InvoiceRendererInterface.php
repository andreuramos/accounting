<?php

namespace App\Domain\Service;

use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\Iban;

interface InvoiceRendererInterface
{
    public function __invoke(InvoiceAggregate $invoiceAggregate, ?Iban $iban): string;
}
