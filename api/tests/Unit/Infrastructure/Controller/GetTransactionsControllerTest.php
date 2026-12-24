<?php

namespace Test\Unit\Infrastructure\Controller;

use App\Application\UseCase\GetTransactions\GetTransactionsCommand;
use App\Application\UseCase\GetTransactions\GetTransactionsUseCase;
use App\Domain\Exception\InvalidCredentialsException;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\TransactionDirection;
use App\Infrastructure\Controller\GetTransactionsController;
use Prophecy\Argument;
use Symfony\Component\HttpFoundation\Request;

class GetTransactionsControllerTest extends AuthorizedControllerTest
{
    private $getTransactionsUseCase;

    public function setUp(): void
    {
        parent::setUp();
        $this->getTransactionsUseCase = $this->prophesize(GetTransactionsUseCase::class);
    }

    public function test_unauthorized_fails(): void
    {
        $this->expectException(InvalidCredentialsException::class);

        $this->buildController()(new Request());
    }

    public function test_returns_the_account_transactions_of_the_route_direction(): void
    {
        $transaction = ['id' => 123, 'description' => 'Hops'];
        $this->getTransactionsUseCase->__invoke(Argument::that(
            fn (GetTransactionsCommand $command) => $command->direction === TransactionDirection::Expense
                && $command->accountId == new Id(2)
        ))
            ->shouldBeCalled()
            ->willReturn([$transaction]);
        $request = $this->buildAuthorizedRequest([]);
        $request->attributes->set('direction', TransactionDirection::Expense->value);

        $response = $this->buildController()($request);

        $this->assertEquals([$transaction], json_decode($response->getContent(), true));
    }

    public function test_passes_the_period_on(): void
    {
        $this->getTransactionsUseCase->__invoke(Argument::that(
            fn (GetTransactionsCommand $command) => $command->from == new \DateTime('2026-10-01')
                && $command->to == new \DateTime('2026-12-31')
        ))
            ->shouldBeCalled()
            ->willReturn([]);
        $request = $this->buildAuthorizedRequest([]);
        $request->attributes->set('direction', TransactionDirection::Expense->value);
        $request->query->add(['from' => '2026-10-01', 'to' => '2026-12-31']);

        $response = $this->buildController()($request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_rejects_a_malformed_date(): void
    {
        $this->getTransactionsUseCase->__invoke(Argument::any())->shouldNotBeCalled();
        $request = $this->buildAuthorizedRequest([]);
        $request->attributes->set('direction', TransactionDirection::Expense->value);
        $request->query->add(['to' => '2026-13-01']);

        $response = $this->buildController()($request);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertSame(['error' => 'to: must be a date as YYYY-MM-DD'], json_decode($response->getContent(), true));
    }

    private function buildController(): GetTransactionsController
    {
        return new GetTransactionsController(
            $this->tokenDecoder->reveal(),
            $this->userRepository->reveal(),
            $this->getTransactionsUseCase->reveal(),
        );
    }
}
