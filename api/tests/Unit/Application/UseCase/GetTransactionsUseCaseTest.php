<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetTransactions\GetTransactionsCommand;
use App\Application\UseCase\GetTransactions\GetTransactionsUseCase;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetTransactionsUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_the_account_transactions_of_the_direction(): void
    {
        $transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $transactionRepository->findByAccount(new Id(2), TransactionDirection::Income)
            ->shouldBeCalled()
            ->willReturn([
                new Transaction(
                    new Id(123),
                    new Id(2),
                    TransactionDirection::Income,
                    new Money(3500),
                    "invoice 2026-00001",
                    new \DateTime('2026-12-01'),
                    new Id(9),
                ),
            ]);
        $useCase = new GetTransactionsUseCase($transactionRepository->reveal());

        $transactions = $useCase(new GetTransactionsCommand(new Id(2), TransactionDirection::Income));

        $this->assertEquals([[
            'id' => 123,
            'account_id' => 2,
            'amount_cents' => 3500,
            'currency' => 'EUR',
            'description' => "invoice 2026-00001",
            'date' => '2026-12-01',
        ]], $transactions);
    }
}
