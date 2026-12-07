<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\SetUserTaxData\SetUserTaxDataCommand;
use App\Application\UseCase\SetUserTaxData\SetUserTaxDataUseCase;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\User;
use App\Domain\Exception\TaxIdentityAlreadySetException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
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

    private $taxIdentityRepository;
    private $userRepository;

    public function setUp(): void
    {
        parent::setUp();
        $this->taxIdentityRepository = $this->prophesize(TaxIdentityRepositoryInterface::class);
        $this->userRepository = $this->prophesize(UserRepositoryInterface::class);
    }

    public function test_empty_name_fails()
    {
        $user = new User(new Id(1), new Email("my@email.com"), "");
        $command = new SetUserTaxDataCommand(
            $user, "", "43186322G", "Fake street 123", "07013"
        );
        $useCase = $this->getUseCase();

        $this->expectException(\InvalidArgumentException::class);

        $useCase($command);
    }

    public function test_creates_tax_identity_and_links_it_to_user()
    {
        $user = new User(new Id(1), new Email("my@email.com"), "");
        $command = new SetUserTaxDataCommand(
            $user, "Moixa Brewing", "B076546846", "Fake street 123", "07013"
        );
        $this->taxIdentityRepository->getByUserIdOrFail($user->id())
            ->willThrow(TaxIdentityNotFoundException::class);
        $this->taxIdentityRepository->save(Argument::type(TaxIdentity::class))
            ->shouldBeCalled();
        $this->userRepository->linkTaxIdentityToUser(Argument::type(Id::class), Argument::any())
            ->shouldBeCalled();
        $useCase = $this->getUseCase();

        $useCase($command);
    }

    public function test_fails_when_user_already_has_tax_data()
    {
        $user = new User(new Id(1), new Email("my@email.com"), "");
        $command = new SetUserTaxDataCommand(
            $user, "Moixa Brewing", "B076546846", "Fake street 123", "07013"
        );
        $this->taxIdentityRepository->getByUserIdOrFail($user->id())
            ->willReturn(new TaxIdentity(
                new Id(3), "Moixa", "Moixa Brewing", "B076546846", new Address("Old street 1", "07001")
            ));
        $this->taxIdentityRepository->save(Argument::any())->shouldNotBeCalled();
        $this->userRepository->linkTaxIdentityToUser(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TaxIdentityAlreadySetException::class);

        $this->getUseCase()($command);
    }

    private function getUseCase(): SetUserTaxDataUseCase
    {
        return new SetUserTaxDataUseCase(
            $this->taxIdentityRepository->reveal(),
            $this->userRepository->reveal(),
        );
    }
}
