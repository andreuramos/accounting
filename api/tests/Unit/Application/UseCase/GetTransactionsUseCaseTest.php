<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetTransactions\GetTransactionsCommand;
use App\Application\UseCase\GetTransactions\GetTransactionsUseCase;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetTransactionsUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_the_account_transactions_of_the_direction_with_their_attachment_count(): void
    {
        $transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $attachmentRepository = $this->prophesize(AttachmentRepositoryInterface::class);
        $attachmentRepository->countByTransactions(new Id(2), [new Id(123), new Id(122)])->willReturn([123 => 2]);
        $transactionRepository->findByAccount(new Id(2), TransactionDirection::Income, null, null)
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
                    new TransactionInvoice(
                        new InvoiceNumber('2026-00001'),
                        'Atomic Garden',
                        new \DateTime('2026-12-05'),
                        new Money(735),
                        new Money(4235),
                    ),
                ),
                new Transaction(
                    new Id(122),
                    new Id(2),
                    TransactionDirection::Income,
                    new Money(1000),
                    "Fair sales",
                    new \DateTime('2026-11-30'),
                ),
            ]);
        $useCase = new GetTransactionsUseCase($transactionRepository->reveal(), $attachmentRepository->reveal());

        $transactions = $useCase(new GetTransactionsCommand(new Id(2), TransactionDirection::Income));

        $this->assertEquals([[
            'id' => 123,
            'account_id' => 2,
            'amount_cents' => 3500,
            'currency' => 'EUR',
            'description' => "invoice 2026-00001",
            'date' => '2026-12-01',
            'invoice' => [
                'invoice_number' => '2026-00001',
                'counterparty_name' => 'Atomic Garden',
                'paid_on' => '2026-12-05',
                'vat_amount_cents' => 735,
                'total_amount_cents' => 4235,
            ],
            'category' => null,
            'deductible' => null,
            'non_deductible_reason' => null,
            'attachment_count' => 2,
        ], [
            'id' => 122,
            'account_id' => 2,
            'amount_cents' => 1000,
            'currency' => 'EUR',
            'description' => "Fair sales",
            'date' => '2026-11-30',
            'invoice' => null,
            'category' => null,
            'deductible' => null,
            'non_deductible_reason' => null,
            'attachment_count' => 0,
        ]], $transactions);
    }

    public function test_returns_the_transactions_of_the_period(): void
    {
        $from = new \DateTime('2026-10-01');
        $to = new \DateTime('2026-12-31');
        $transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $transactionRepository->findByAccount(new Id(2), TransactionDirection::Expense, $from, $to)
            ->shouldBeCalled()
            ->willReturn([]);
        $attachmentRepository = $this->prophesize(AttachmentRepositoryInterface::class);
        $attachmentRepository->countByTransactions(new Id(2), [])->willReturn([]);
        $useCase = new GetTransactionsUseCase($transactionRepository->reveal(), $attachmentRepository->reveal());

        $transactions = $useCase(new GetTransactionsCommand(new Id(2), TransactionDirection::Expense, $from, $to));

        $this->assertSame([], $transactions);
    }
}
