<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetBusiness\GetBusinessCommand;
use App\Application\UseCase\GetBusiness\GetBusinessUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetBusinessUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_a_business_of_the_account(): void
    {
        $businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $businessRepository->findById(new Id(3), new Id(5))->willReturn(new Business(
            new Id(5),
            new Id(3),
            "Bar Moix",
            new TaxIdentity(new Id(9), "Moix SL", "B07123456", new Address("C Major 1", "07001")),
            Language::Catalan,
        ));

        $business = (new GetBusinessUseCase($businessRepository->reveal()))(
            new GetBusinessCommand(new Id(3), new Id(5))
        );

        $this->assertSame([
            'id' => 5,
            'name' => "Bar Moix",
            'tax_name' => "Moix SL",
            'tax_number' => "B07123456",
            'tax_address' => "C Major 1",
            'tax_zip_code' => "07001",
            'language' => 'ca',
        ], $business);
    }

    public function test_fails_when_the_account_has_no_such_business(): void
    {
        $businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $businessRepository->findById(new Id(3), new Id(5))->willReturn(null);

        $this->expectException(BusinessNotFoundException::class);

        (new GetBusinessUseCase($businessRepository->reveal()))(new GetBusinessCommand(new Id(3), new Id(5)));
    }
}
