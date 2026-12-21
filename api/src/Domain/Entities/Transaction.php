<?php

namespace App\Domain\Entities;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;

class Transaction
{
    public readonly ?Deductibility $deductibility;

    /** @param ?Deductibility $deductibility null for an expense: the default, by whether it has an invoice */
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
        ?Deductibility $deductibility = null,
    ) {
        if (TransactionDirection::Income === $direction) {
            if (null !== $category) {
                throw new InvalidArgumentException('category', 'an income cannot have an expense category');
            }
            if (null !== $deductibility) {
                throw new InvalidArgumentException('deductible', 'only an expense can be deductible or not');
            }
        }
        $this->deductibility = TransactionDirection::Expense === $direction
            ? $deductibility ?? Deductibility::byDefault(null !== $invoiceId)
            : null;
    }

    public function withCategory(ExpenseCategory $category): self
    {
        return $this->with($category, $this->deductibility);
    }

    public function withDeductibility(Deductibility $deductibility): self
    {
        return $this->with($this->category, $deductibility);
    }

    private function with(?ExpenseCategory $category, ?Deductibility $deductibility): self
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
            $deductibility,
        );
    }
}
