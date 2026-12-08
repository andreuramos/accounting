<?php

namespace Test\Unit\Application\Service;

use App\Application\Service\TaxIdentityResolver;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class TaxIdentityResolverTest extends TestCase
{
    use ProphecyTrait;

    private $businessRepository;

    protected function setUp(): void
    {
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
    }

    public function test_a_new_business_is_saved_in_the_account_and_the_invoice_gets_its_tax_identity(): void
    {
        $typed = $this->business(null, "Bar Moix", "C Major 1");
        $stored = $this->business(7, "Bar Moix", "C Major 1");
        $this->businessRepository->findByTaxNumber(new Id(2), "B07123456")->willReturn(null, $stored);

        $this->businessRepository->save($typed)->shouldBeCalledOnce();

        $this->assertEquals($stored->taxIdentity, $this->resolver()->forBusiness($typed));
    }

    public function test_an_existing_business_keeps_its_data_and_the_invoice_gets_them(): void
    {
        $stored = $this->business(7, "Stored name", "Stored st 1");
        $this->businessRepository->findByTaxNumber(new Id(2), "B07123456")->willReturn($stored);

        $this->businessRepository->save(Argument::any())->shouldNotBeCalled();

        $taxIdentity = $this->resolver()->forBusiness($this->business(null, "Typed again", "Elsewhere 2"));

        $this->assertEquals($stored->taxIdentity, $taxIdentity);
    }

    public function test_the_account_tax_identity_is_the_one_of_its_own_business(): void
    {
        $own = $this->business(7, "Moixa", "C Major 1");
        $this->businessRepository->findOwn(new Id(2))->willReturn($own);

        $this->assertEquals($own->taxIdentity, $this->resolver()->forAccount(new Id(2)));
    }

    public function test_an_account_without_its_own_business_has_no_tax_identity(): void
    {
        $this->businessRepository->findOwn(new Id(2))->willReturn(null);

        $this->expectException(TaxIdentityNotFoundException::class);

        $this->resolver()->forAccount(new Id(2));
    }

    private function resolver(): TaxIdentityResolver
    {
        return new TaxIdentityResolver($this->businessRepository->reveal());
    }

    private function business(?int $id, string $name, string $street): Business
    {
        return new Business(
            new Id($id),
            new Id(2),
            $name,
            new TaxIdentity(new Id($id), $name, "Moix SL", "B07123456", new Address($street, "07001")),
        );
    }
}
