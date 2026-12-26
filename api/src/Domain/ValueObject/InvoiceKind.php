<?php

namespace App\Domain\ValueObject;

enum InvoiceKind: string
{
    case Full = 'full';
    case Simplified = 'simplified';
}
