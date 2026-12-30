<?php

namespace Test\Fixtures;

use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;

class Invoices
{
    public static function full(string $number = '2026-00001'): FullInvoice
    {
        return new FullInvoice(
            new Id(9),
            new InvoiceNumber($number),
            new TaxIdentity(new Id(1), "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new TaxIdentity(new Id(2), "Jaume Pons", "43186666T", new Address("C Major 23", "07001")),
            new \DateTime('2026-11-28'),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
        );
    }
}
