<?php

namespace App\Domain\ValueObject;

enum InvoiceDirection: string
{
    case Emitted = 'emitted';
    case Received = 'received';
}
