<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UpdateExpense\UpdateExpenseCommand;
use App\Application\UseCase\UpdateExpense\UpdateExpenseUseCase;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class UpdateExpenseUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;

    public function setUp(): void
    {
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
    }

    public function test_sets_the_category_and_returns_the_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Expense));
        $this->transactionRepository->save($this->transaction(TransactionDirection::Expense, ExpenseCategory::Fixed))
            ->shouldBeCalled()
            ->willReturn(new Id(7));

        $expense = $this->buildUseCase()(new UpdateExpenseCommand(new Id(2), new Id(7), ExpenseCategory::Fixed));

        $this->assertSame('fixed', $expense['category']);
        $this->assertSame(7, $expense['id']);
    }

    public function test_keeps_what_is_not_given(): void
    {
        $expense = $this->transaction(
            TransactionDirection::Expense,
            ExpenseCategory::Material,
            new Deductibility(false, 'Personal vehicle'),
        );
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn($expense);
        $this->transactionRepository->save($expense)->shouldBeCalled()->willReturn(new Id(7));

        $updated = $this->buildUseCase()(new UpdateExpenseCommand(new Id(2), new Id(7)));

        $this->assertSame('material', $updated['category']);
        $this->assertFalse($updated['deductible']);
        $this->assertSame('Personal vehicle', $updated['non_deductible_reason']);
    }

    public function test_sets_whether_it_is_deductible_and_why_not(): void
    {
        $notDeductible = new Deductibility(false, 'No invoice');
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Expense, ExpenseCategory::Fixed));
        $this->transactionRepository
            ->save($this->transaction(TransactionDirection::Expense, ExpenseCategory::Fixed, $notDeductible))
            ->shouldBeCalled()
            ->willReturn(new Id(7));

        $expense = $this->buildUseCase()(
            new UpdateExpenseCommand(new Id(2), new Id(7), deductibility: $notDeductible)
        );

        $this->assertSame('fixed', $expense['category']);
        $this->assertFalse($expense['deductible']);
        $this->assertSame('No invoice', $expense['non_deductible_reason']);
    }

    public function test_fails_when_the_account_has_no_such_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);
        $this->transactionRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new UpdateExpenseCommand(new Id(2), new Id(7), ExpenseCategory::Fixed));
    }

    public function test_an_income_is_not_an_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Income));
        $this->transactionRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new UpdateExpenseCommand(new Id(2), new Id(7), ExpenseCategory::Fixed));
    }

    private function transaction(
        TransactionDirection $direction,
        ?ExpenseCategory $category = null,
        ?Deductibility $deductibility = null,
    ): Transaction {
        return new Transaction(
            new Id(7),
            new Id(2),
            $direction,
            new Money(1250),
            "Rent",
            new \DateTime('2026-12-01'),
            category: $category,
            deductibility: $deductibility,
        );
    }

    private function buildUseCase(): UpdateExpenseUseCase
    {
        return new UpdateExpenseUseCase($this->transactionRepository->reveal());
    }
}
