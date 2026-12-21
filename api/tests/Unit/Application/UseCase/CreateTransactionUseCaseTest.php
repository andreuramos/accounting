<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\CreateTransaction\CreateTransactionCommand;
use App\Application\UseCase\CreateTransaction\CreateTransactionUseCase;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class CreateTransactionUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_saves_the_transaction_and_returns_its_id(): void
    {
        $transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $transactionRepository->save(new Transaction(
            new Id(null),
            new Id(2),
            TransactionDirection::Expense,
            new Money(1250),
            "Hops",
            new \DateTime('2026-12-01'),
            category: ExpenseCategory::Production,
            deductibility: new Deductibility(false, 'No invoice'),
        ))
            ->shouldBeCalled()
            ->willReturn(new Id(7));
        $useCase = new CreateTransactionUseCase($transactionRepository->reveal());

        $id = $useCase(new CreateTransactionCommand(
            new Id(2),
            TransactionDirection::Expense,
            1250,
            "Hops",
            '2026-12-01',
            ExpenseCategory::Production,
            new Deductibility(false, 'No invoice'),
        ));

        $this->assertEquals(new Id(7), $id);
    }
}
