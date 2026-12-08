<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\SetUserTaxData\SetUserTaxDataCommand;
use App\Application\UseCase\SetUserTaxData\SetUserTaxDataUseCase;
use App\Domain\Entities\Account;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\User;
use App\Domain\Exception\TaxIdentityAlreadySetException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class SetUserTaxDataUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $businessRepository;
    private $accountRepository;
    private $userRepository;
    private User $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->accountRepository = $this->prophesize(AccountRepositoryInterface::class);
        $this->userRepository = $this->prophesize(UserRepositoryInterface::class);
        $this->user = new User(new Id(1), new Email("my@email.com"), "");
        $this->user->setAccountId(new Id(2));
    }

    public function test_empty_name_fails()
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->getUseCase()(new SetUserTaxDataCommand($this->user, "", "43186322G", "Fake street 123", "07013"));
    }

    public function test_the_tax_data_become_the_account_own_business()
    {
        $this->businessRepository->findOwn(new Id(2))->willReturn(null);
        $this->businessRepository->findByTaxNumber(new Id(2), "B076546846")->willReturn($this->stored());
        $this->accountRepository->getByIdOrFail(new Id(2))->willReturn(new Account(new Id(2), new Id(1)));
        $this->userRepository->linkTaxIdentityToUser(Argument::cetera())->will(function () {
        });

        $this->businessRepository->save(new Business(
            new Id(null),
            new Id(2),
            "Moixa Brewing",
            new TaxIdentity(
                new Id(null),
                "Moixa Brewing",
                "Moixa Brewing",
                "B076546846",
                new Address("Fake street 123", "07013"),
            ),
        ))->shouldBeCalledOnce();
        $this->accountRepository->save(new Account(new Id(2), new Id(1), null, new Id(8)))->shouldBeCalledOnce();

        $this->getUseCase()($this->command());
    }

    public function test_links_the_user_to_the_tax_identity_of_the_business()
    {
        $this->businessRepository->findOwn(new Id(2))->willReturn(null);
        $this->businessRepository->save(Argument::any())->will(function () {
        });
        $this->businessRepository->findByTaxNumber(new Id(2), "B076546846")->willReturn($this->stored());
        $this->accountRepository->getByIdOrFail(new Id(2))->willReturn(new Account(new Id(2), new Id(1)));
        $this->accountRepository->save(Argument::any())->will(function () {
        });

        $this->userRepository->linkTaxIdentityToUser(new Id(1), new Id(3))->shouldBeCalledOnce();

        $this->getUseCase()($this->command());
    }

    public function test_fails_when_the_account_already_has_tax_data()
    {
        $this->businessRepository->findOwn(new Id(2))->willReturn($this->stored());
        $this->businessRepository->save(Argument::any())->shouldNotBeCalled();
        $this->userRepository->linkTaxIdentityToUser(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TaxIdentityAlreadySetException::class);

        $this->getUseCase()($this->command());
    }

    private function command(): SetUserTaxDataCommand
    {
        return new SetUserTaxDataCommand($this->user, "Moixa Brewing", "B076546846", "Fake street 123", "07013");
    }

    private function stored(): Business
    {
        return new Business(
            new Id(8),
            new Id(2),
            "Moixa Brewing",
            new TaxIdentity(
                new Id(3),
                "Moixa Brewing",
                "Moixa Brewing",
                "B076546846",
                new Address("Fake street 123", "07013"),
            ),
        );
    }

    private function getUseCase(): SetUserTaxDataUseCase
    {
        return new SetUserTaxDataUseCase(
            $this->businessRepository->reveal(),
            $this->accountRepository->reveal(),
            $this->userRepository->reveal(),
        );
    }
}
