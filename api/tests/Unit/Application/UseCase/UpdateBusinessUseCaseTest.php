<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UpdateBusiness\UpdateBusinessCommand;
use App\Application\UseCase\UpdateBusiness\UpdateBusinessUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\BusinessAlreadyExistsException;
use App\Domain\Exception\BusinessNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Language;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class UpdateBusinessUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $businessRepository;

    public function setUp(): void
    {
        parent::setUp();
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->businessRepository->findById(new Id(3), new Id(5))->willReturn($this->business());
    }

    public function test_renaming_keeps_the_tax_identity(): void
    {
        $this->businessRepository->save($this->business(name: "Can Moix"))->shouldBeCalledOnce();

        $updated = $this->update(name: "Can Moix");

        $this->assertSame([
            'id' => 5,
            'name' => "Can Moix",
            'tax_name' => "Moix SL",
            'tax_number' => "B07123456",
            'tax_address' => "C Major 1",
            'tax_zip_code' => "07001",
            'language' => 'ca',
        ], $updated);
    }

    public function test_changing_some_tax_data_adds_a_tax_identity_with_the_rest_unchanged(): void
    {
        $this->businessRepository->save($this->business(
            taxIdentity: new TaxIdentity(new Id(null), "Moix SL", "B07123456", new Address("C Nou 2", "07001")),
        ))->shouldBeCalledOnce();

        $updated = $this->update(taxAddress: "C Nou 2");

        $this->assertSame("C Nou 2", $updated['tax_address']);
    }

    public function test_sending_the_same_tax_data_keeps_the_tax_identity(): void
    {
        $this->businessRepository->save($this->business())->shouldBeCalledOnce();

        $this->update(
            name: "Bar Moix",
            taxName: "Moix SL",
            taxNumber: "B07123456",
            taxAddress: "C Major 1",
            taxZipCode: "07001",
        );
    }

    public function test_changes_the_tax_number_to_a_free_one(): void
    {
        $this->businessRepository->findByTaxNumber(new Id(3), "B07999999")->willReturn(null);
        $this->businessRepository->save($this->business(
            taxIdentity: new TaxIdentity(new Id(null), "Moix SL", "B07999999", new Address("C Major 1", "07001")),
        ))->shouldBeCalledOnce();

        $this->update(taxNumber: "B07999999");
    }

    public function test_corrects_the_case_of_the_own_tax_number(): void
    {
        // the database compares tax numbers ignoring case, so it finds the business itself
        $this->businessRepository->findByTaxNumber(new Id(3), "b07123456")->willReturn($this->business());
        $this->businessRepository->save(Argument::type(Business::class))->shouldBeCalledOnce();

        $this->assertSame("b07123456", $this->update(taxNumber: "b07123456")['tax_number']);
    }

    public function test_changes_only_the_language(): void
    {
        $this->businessRepository->save($this->business(language: Language::English))->shouldBeCalledOnce();

        $this->assertSame('en', $this->update(language: Language::English)['language']);
    }

    public function test_removes_the_language(): void
    {
        $this->businessRepository->save($this->business(language: null))->shouldBeCalledOnce();

        $this->assertNull($this->update(removeLanguage: true)['language']);
    }

    public function test_fails_when_another_business_has_the_tax_number(): void
    {
        $this->businessRepository->findByTaxNumber(new Id(3), "B07999999")->willReturn(new Business(
            new Id(6),
            new Id(3),
            "Another",
            new TaxIdentity(new Id(10), "Another SL", "B07999999", new Address("C Major 3", "07001")),
        ));
        $this->businessRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(BusinessAlreadyExistsException::class);

        $this->update(taxNumber: "B07999999");
    }

    public function test_fails_when_the_account_has_no_such_business(): void
    {
        $this->businessRepository->findById(new Id(3), new Id(5))->willReturn(null);
        $this->businessRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(BusinessNotFoundException::class);

        $this->update(name: "Can Moix");
    }

    private function update(mixed ...$fields): array
    {
        return (new UpdateBusinessUseCase($this->businessRepository->reveal()))(
            new UpdateBusinessCommand(new Id(3), new Id(5), ...$fields)
        );
    }

    private function business(
        string $name = "Bar Moix",
        ?TaxIdentity $taxIdentity = null,
        ?Language $language = Language::Catalan,
    ): Business {
        return new Business(
            new Id(5),
            new Id(3),
            $name,
            $taxIdentity
                ?? new TaxIdentity(new Id(9), "Moix SL", "B07123456", new Address("C Major 1", "07001")),
            $language,
        );
    }
}
