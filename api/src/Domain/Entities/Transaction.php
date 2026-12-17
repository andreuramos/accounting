<?php

namespace App\Domain\Entities;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;

class Transaction
{
    public function __construct(
        public readonly Id $id,
        public readonly Id $accountId,
        public readonly TransactionDirection $direction,
        public readonly Money $amount,
        public readonly string $description,
        public readonly \DateTime $date,
        public readonly ?Id $invoiceId = null,
        public readonly ?TransactionInvoice $invoice = null,
    ) {
    }
}
