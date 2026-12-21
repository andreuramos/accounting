<?php

namespace Test\Unit\Domain\Entities;

use App\Domain\Entities\Transaction;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Deductibility;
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

    public function test_an_expense_with_an_invoice_is_deductible_by_default(): void
    {
        $this->assertEquals(new Deductibility(true), $this->transaction(TransactionDirection::Expense, invoiceId: new Id(9))->deductibility);
    }

    public function test_an_expense_without_an_invoice_is_not_deductible_by_default(): void
    {
        $this->assertEquals(new Deductibility(false), $this->transaction(TransactionDirection::Expense)->deductibility);
    }

    public function test_an_expense_keeps_the_deductibility_it_is_given(): void
    {
        $notDeductible = new Deductibility(false, 'Personal use');
        $expense = $this->transaction(TransactionDirection::Expense, deductibility: $notDeductible, invoiceId: new Id(9));

        $this->assertSame($notDeductible, $expense->deductibility);
        $this->assertEquals(new Deductibility(true), $expense->withDeductibility(new Deductibility(true))->deductibility);
    }

    public function test_changing_one_keeps_the_other(): void
    {
        $expense = $this->transaction(TransactionDirection::Expense, ExpenseCategory::Fixed, new Deductibility(true));

        $this->assertEquals(new Deductibility(true), $expense->withCategory(ExpenseCategory::Material)->deductibility);
        $this->assertSame(ExpenseCategory::Fixed, $expense->withDeductibility(new Deductibility(false))->category);
    }

    public function test_an_income_is_neither_deductible_nor_not(): void
    {
        $this->assertNull($this->transaction(TransactionDirection::Income, invoiceId: new Id(9))->deductibility);
    }

    public function test_an_income_cannot_be_given_a_deductibility(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('deductible: only an expense can be deductible or not');

        $this->transaction(TransactionDirection::Income, deductibility: new Deductibility(true));
    }

    public function test_a_deductible_expense_has_no_reason_not_to_be(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('non_deductible_reason: only a non-deductible expense has one');

        new Deductibility(true, 'No invoice');
    }

    private function transaction(
        TransactionDirection $direction,
        ?ExpenseCategory $category = null,
        ?Deductibility $deductibility = null,
        ?Id $invoiceId = null,
    ): Transaction {
        return new Transaction(
            new Id(1),
            new Id(1),
            $direction,
            new Money(1000),
            'Malt',
            new \DateTime('2026-12-20'),
            $invoiceId,
            category: $category,
            deductibility: $deductibility,
        );
    }
}
