<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetUser\GetUserUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\User;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetUserUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $userRepository;
    private $businessRepository;
    private Email $email;
    private User $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->userRepository = $this->prophesize(UserRepositoryInterface::class);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->email = new Email("my@email.com");
        $this->user = new User(new Id(1), $this->email, "");
        $this->userRepository->getByEmailOrFail($this->email)->willReturn($this->user);
    }

    public function test_returns_array_with_email_and_no_password()
    {
        $this->businessRepository->getByUserIdOrFail($this->user->id())
            ->willThrow(BusinessNotFoundException::class);

        $result = $this->buildUseCase()($this->email);

        $this->assertArrayHasKey('email', $result);
        $this->assertArrayNotHasKey('passwordHash', $result);
    }

    public function test_tax_data_is_null_when_user_has_no_business()
    {
        $this->businessRepository->getByUserIdOrFail($this->user->id())
            ->willThrow(BusinessNotFoundException::class);

        $result = $this->buildUseCase()($this->email);

        $this->assertArrayHasKey('tax_data', $result);
        $this->assertNull($result['tax_data']);
    }

    public function test_returns_tax_data_of_user_business()
    {
        $this->businessRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new Business(
                new Id(5),
                "Moixa",
                "Moixa Brewing SL",
                "B12345678",
                new Address("C Major 1", "07001"),
            ));

        $result = $this->buildUseCase()($this->email);

        $this->assertSame([
            'name' => "Moixa",
            'tax_name' => "Moixa Brewing SL",
            'tax_number' => "B12345678",
            'tax_address_street' => "C Major 1",
            'tax_address_zip_code' => "07001",
        ], $result['tax_data']);
    }

    private function buildUseCase(): GetUserUseCase
    {
        return new GetUserUseCase(
            $this->userRepository->reveal(),
            $this->businessRepository->reveal(),
        );
    }
}
