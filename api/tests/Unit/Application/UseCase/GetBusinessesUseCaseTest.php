<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetBusinesses\GetBusinessesCommand;
use App\Application\UseCase\GetBusinesses\GetBusinessesUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetBusinessesUseCaseTest extends TestCase
{
    use ProphecyTrait;

    public function test_returns_the_businesses_of_the_account(): void
    {
        $businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $businessRepository->findCustomersAndSuppliers(new Id(3))->willReturn([
            new Business(
                new Id(5),
                new Id(3),
                "Bar Moix",
                new TaxIdentity(new Id(9), "Moix SL", "B07123456", new Address("C Major 1", "07001")),
                Language::Catalan,
            ),
        ]);

        $businesses = (new GetBusinessesUseCase($businessRepository->reveal()))(new GetBusinessesCommand(new Id(3)));

        $this->assertSame([[
            'id' => 5,
            'name' => "Bar Moix",
            'tax_name' => "Moix SL",
            'tax_number' => "B07123456",
            'tax_address' => "C Major 1",
            'tax_zip_code' => "07001",
            'language' => 'ca',
        ]], $businesses);
    }
}
