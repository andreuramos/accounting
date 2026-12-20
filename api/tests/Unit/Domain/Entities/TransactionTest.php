<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Transaction;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;

class TransactionTest extends TestCase
{
    public function test_an_expense_can_have_a_category(): void
    {
        $expense = $this->transaction(TransactionDirection::Expense, ExpenseCategory::Material);

        $this->assertSame(ExpenseCategory::Material, $expense->category);
    }

    public function test_an_income_cannot_have_an_expense_category(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('category: an income cannot have an expense category');

        $this->transaction(TransactionDirection::Income, ExpenseCategory::Material);
    }

    public function test_an_income_cannot_be_given_an_expense_category(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->transaction(TransactionDirection::Income)->withCategory(ExpenseCategory::Fixed);
    }

    private function transaction(TransactionDirection $direction, ?ExpenseCategory $category = null): Transaction
    {
        return new Transaction(
            new Id(1),
            new Id(1),
            $direction,
            new Money(1000),
            'Malt',
            new \DateTime('2026-12-20'),
            category: $category,
        );
    }
}
