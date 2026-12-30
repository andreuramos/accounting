<?php

namespace App\Application\DTO;

class ExposableInvoices
{
    /** @param array[] $summaries as ExposableInvoice::summary builds them */
    public function __construct(private readonly array $summaries)
    {
    }

    public function __toArray(): array
    {
        return $this->summaries;
    }
}
