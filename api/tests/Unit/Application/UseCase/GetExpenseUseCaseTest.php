<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetExpense\GetExpenseCommand;
use App\Application\UseCase\GetExpense\GetExpenseUseCase;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetExpenseUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;

    public function setUp(): void
    {
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
    }

    public function test_returns_the_expense_of_the_account(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Expense));

        $expense = $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));

        $this->assertSame(7, $expense['id']);
        $this->assertSame('Rent', $expense['description']);
        $this->assertSame('fixed', $expense['category']);
    }

    public function test_fails_when_the_account_has_no_such_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));
    }

    public function test_an_income_is_not_an_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Income));

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));
    }

    private function transaction(TransactionDirection $direction): Transaction
    {
        return new Transaction(
            new Id(7),
            new Id(2),
            $direction,
            new Money(1250),
            "Rent",
            new \DateTime('2026-12-01'),
            category: TransactionDirection::Expense === $direction ? ExpenseCategory::Fixed : null,
        );
    }

    private function buildUseCase(): GetExpenseUseCase
    {
        return new GetExpenseUseCase($this->transactionRepository->reveal());
    }
}
