<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\ExpenseCategory;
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
        public readonly ?ExpenseCategory $category = null,
    ) {
        if (null !== $category && TransactionDirection::Income === $direction) {
            throw new InvalidArgumentException('category', 'an income cannot have an expense category');
        }
    }

    public function withCategory(ExpenseCategory $category): self
    {
        return new self(
            $this->id,
            $this->accountId,
            $this->direction,
            $this->amount,
            $this->description,
            $this->date,
            $this->invoiceId,
            $this->invoice,
            $category,
        );
    }
}
