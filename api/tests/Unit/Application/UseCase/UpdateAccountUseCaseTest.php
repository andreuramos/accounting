<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UpdateAccount\UpdateAccountCommand;
use App\Application\UseCase\UpdateAccount\UpdateAccountUseCase;
use App\Domain\Entities\Account;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class UpdateAccountUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $accountRepository;

    public function setUp(): void
    {
        $this->accountRepository = $this->prophesize(AccountRepositoryInterface::class);
    }

    public function test_saves_the_iban(): void
    {
        $this->accountRepository->getByIdOrFail(Argument::any())->willReturn(new Account(new Id(3), new Id(7)));

        $this->accountRepository->save(Argument::that(
            fn (Account $account) => $account->id->getInt() === 3
                && $account->mainUserId->getInt() === 7
                && $account->iban?->value === 'ES9121000418450200051332'
        ))->shouldBeCalled();

        $this->buildUseCase()(new UpdateAccountCommand(new Id(3), 'ES91 2100 0418 4502 0005 1332'));
    }

    public function test_removes_the_iban(): void
    {
        $this->accountRepository->getByIdOrFail(Argument::any())
            ->willReturn(new Account(new Id(3), new Id(7), new Iban('ES9121000418450200051332')));

        $this->accountRepository->save(Argument::that(fn (Account $account) => null === $account->iban))
            ->shouldBeCalled();

        $this->buildUseCase()(new UpdateAccountCommand(new Id(3), removeIban: true));
    }

    public function test_changes_the_default_language_and_keeps_the_rest(): void
    {
        $iban = new Iban('ES9121000418450200051332');
        $this->accountRepository->getByIdOrFail(new Id(3))
            ->willReturn(new Account(new Id(3), new Id(7), $iban, new Id(5)));

        $this->accountRepository->save(new Account(new Id(3), new Id(7), $iban, new Id(5), Language::English))
            ->shouldBeCalledOnce();

        $this->buildUseCase()(new UpdateAccountCommand(new Id(3), defaultLanguage: Language::English));
    }

    public function test_changing_the_iban_keeps_the_default_language(): void
    {
        $this->accountRepository->getByIdOrFail(new Id(3))
            ->willReturn(new Account(new Id(3), new Id(7), defaultLanguage: Language::Catalan));

        $this->accountRepository->save(Argument::that(
            fn (Account $account) => Language::Catalan === $account->defaultLanguage
        ))->shouldBeCalledOnce();

        $this->buildUseCase()(new UpdateAccountCommand(new Id(3), 'ES9121000418450200051332'));
    }

    public function test_does_not_save_an_invalid_iban(): void
    {
        $this->accountRepository->getByIdOrFail(Argument::any())->willReturn(new Account(new Id(3), new Id(7)));
        $this->accountRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvalidArgumentException::class);

        $this->buildUseCase()(new UpdateAccountCommand(new Id(3), 'ES0000000000000000000000'));
    }

    private function buildUseCase(): UpdateAccountUseCase
    {
        return new UpdateAccountUseCase($this->accountRepository->reveal());
    }
}
