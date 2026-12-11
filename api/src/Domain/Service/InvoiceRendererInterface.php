<?php

namespace App\Domain\Service;

use App\Domain\Entities\InvoiceAggregate;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\Logo;

interface InvoiceRendererInterface
{
    public function __invoke(
        InvoiceAggregate $invoiceAggregate,
        Language $language,
        ?Iban $iban,
        ?Logo $logo,
    ): string;
}
