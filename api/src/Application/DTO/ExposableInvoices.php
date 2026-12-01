<?php

namespace App\Application\DTO;

use App\Domain\Entities\InvoiceAggregate;

class ExposableInvoices
{
    private array $exposableInvoiceData = [];

    public function __construct(array $invoices)
    {
        /** @var InvoiceAggregate $invoice */
        foreach ($invoices as $invoice) {
            $this->exposableInvoiceData[] = ExposableInvoice::summary($invoice);
        }
    }

    public function __toArray(): array
    {
        return $this->exposableInvoiceData;
    }
}
