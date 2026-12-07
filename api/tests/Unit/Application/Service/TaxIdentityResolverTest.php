<?php

namespace Test\Unit\Application\Service;

use App\Application\Service\TaxIdentityResolver;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class TaxIdentityResolverTest extends TestCase
{
    use ProphecyTrait;

    private $businessRepository;
    private $taxIdentityRepository;

    protected function setUp(): void
    {
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->taxIdentityRepository = $this->prophesize(TaxIdentityRepositoryInterface::class);
    }

    public function test_a_new_business_is_saved_in_the_account(): void
    {
        $business = $this->business("Bar Moix", "C Major 1");
        $this->businessRepository->findByTaxNumber(new Id(2), "B07123456")->willReturn(null);
        $this->taxIdentityRepository->findMatching($business->taxIdentity())->willReturn($this->stored($business));

        $this->businessRepository->save($business)->shouldBeCalledOnce();

        $this->resolver()->forBusiness($business);
    }

    public function test_an_existing_business_keeps_its_data_and_the_invoice_gets_them(): void
    {
        $existing = $this->business("Stored name", "Stored st 1");
        $this->businessRepository->findByTaxNumber(new Id(2), "B07123456")->willReturn($existing);
        $this->businessRepository->save(Argument::any())->shouldNotBeCalled();
        $this->taxIdentityRepository->findMatching($existing->taxIdentity())->willReturn($this->stored($existing));

        $taxIdentity = $this->resolver()->forBusiness($this->business("Typed again", "Elsewhere 2"));

        $this->assertEquals($this->stored($existing), $taxIdentity);
    }

    public function test_reuses_the_tax_identity_matching_the_business(): void
    {
        $business = $this->business("Bar Moix", "C Major 1");
        $this->businessRepository->findByTaxNumber(Argument::cetera())->willReturn($business);
        $this->taxIdentityRepository->findMatching($business->taxIdentity())->willReturn($this->stored($business));

        $this->taxIdentityRepository->save(Argument::any())->shouldNotBeCalled();

        $this->assertEquals($this->stored($business), $this->resolver()->forBusiness($business));
    }

    public function test_creates_a_tax_identity_when_none_matches_the_business(): void
    {
        $business = $this->business("Bar Moix", "C Major 1");
        $this->businessRepository->findByTaxNumber(Argument::cetera())->willReturn($business);
        $this->taxIdentityRepository->findMatching($business->taxIdentity())->willReturn(null, $this->stored($business));

        $this->taxIdentityRepository->save($business->taxIdentity())->shouldBeCalledOnce();

        $this->assertEquals($this->stored($business), $this->resolver()->forBusiness($business));
    }

    private function resolver(): TaxIdentityResolver
    {
        return new TaxIdentityResolver($this->businessRepository->reveal(), $this->taxIdentityRepository->reveal());
    }

    private function business(string $name, string $street): Business
    {
        return new Business(new Id(null), new Id(2), $name, "Moix SL", "B07123456", new Address($street, "07001"));
    }

    private function stored(Business $business): TaxIdentity
    {
        return new TaxIdentity(
            new Id(7),
            $business->name,
            $business->taxName,
            $business->taxNumber,
            $business->taxAddress,
        );
    }
}
