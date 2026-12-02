<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetAccount\GetAccountCommand;
use App\Application\UseCase\GetAccount\GetAccountUseCase;
use App\Domain\Entities\Account;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class GetAccountUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_the_iban(): void
    {
        $accountRepository = $this->prophesize(AccountRepositoryInterface::class);
        $accountRepository->getByIdOrFail(Argument::that(fn (Id $id) => $id->getInt() === 3))
            ->willReturn(new Account(new Id(3), new Id(7), new Iban('ES9121000418450200051332')));

        $account = (new GetAccountUseCase($accountRepository->reveal()))(new GetAccountCommand(new Id(3)));

        $this->assertSame(['iban' => 'ES9121000418450200051332'], $account);
    }

    public function test_returns_null_iban_when_not_set(): void
    {
        $accountRepository = $this->prophesize(AccountRepositoryInterface::class);
        $accountRepository->getByIdOrFail(Argument::any())->willReturn(new Account(new Id(3), new Id(7)));

        $account = (new GetAccountUseCase($accountRepository->reveal()))(new GetAccountCommand(new Id(3)));

        $this->assertSame(['iban' => null], $account);
    }
}
