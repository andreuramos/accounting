<?php

namespace Test\Unit\Application\UseCase;

use App\Application\Service\TaxIdentityResolver;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceCommand;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\Expense;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\User;
use App\Domain\Exception\InvoiceAlreadyExistsException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\ExpenseRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class ReceiveInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $taxIdentityRepository;
    private $taxIdentityResolver;
    private $invoiceAggregateRepository;
    private $expenseRepository;
    private User $user;
    private ReceiveInvoiceCommand $command;
    
    public function setUp(): void
    {
        $this->taxIdentityRepository = $this->prophesize(TaxIdentityRepositoryInterface::class);
        $this->taxIdentityResolver = $this->prophesize(TaxIdentityResolver::class);
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->expenseRepository = $this->prophesize(ExpenseRepositoryInterface::class);
        $this->user = new User(new Id(1), new Email('a@b.com'), "");
        $this->user->setAccountId(new Id(2));
        $this->command = new ReceiveInvoiceCommand(
            $this->user,
            "Brewery",
            "Brewery SK",
            "B076546546",
            "Camp Llarg 20",
            "07130",
            "20230000232",
            "",
            "2024-01-06",
            3000_00,
            600_00,
        );
    }

    public function test_fails_if_invoice_already_exists(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber("B076546546", new InvoiceNumber("20230000232"))
            ->shouldBeCalled()
            ->willReturn($this->createMock(InvoiceAggregate::class));
        $useCase = $this->buildUseCase();
        
        $this->expectException(InvoiceAlreadyExistsException::class);
        
        $useCase($this->command);
    }
    
    public function test_fails_if_the_invoice_is_saved_by_someone_else_meanwhile(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn($this->buildTaxIdentity("43186322G"));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($this->buildTaxIdentity("B076546546"));
        $this->invoiceAggregateRepository->save(Argument::any())
            ->willThrow(new InvoiceNumberAlreadyTakenException(new InvoiceNumber("20230000232")));
        $this->expenseRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceAlreadyExistsException::class);

        $this->buildUseCase()($this->command);
    }

    public function test_fails_if_user_has_no_tax_data(): void
    {
        $useCase = $this->buildUseCase();
        $this->taxIdentityRepository
            ->getByUserIdOrFail($this->user->id())
            ->shouldBeCalled()
            ->willThrow(new TaxIdentityNotFoundException());
        
        $this->expectException(TaxIdentityNotFoundException::class);
        
        $useCase($this->command);
    }
    
    public function test_the_emitter_is_the_business_in_the_command(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn($this->buildTaxIdentity("43186322G"));

        $this->taxIdentityResolver->forBusiness(Argument::that(
            fn (Business $business) => $business->id == new Id(null)
                && $business->accountId == new Id(2)
                && $business->name === "Brewery"
                && $business->taxName === "Brewery SK"
                && $business->taxNumber === "B076546546"
                && $business->taxAddress == new Address("Camp Llarg 20", "07130")
        ))->shouldBeCalledOnce()->willReturn(new TaxIdentity(
            new Id(7),
            "Brewery",
            "Brewery SK",
            "B076546546",
            new Address("Camp Llarg 20", "07130"),
        ));
        $this->invoiceAggregateRepository->save(Argument::that(
            fn (InvoiceAggregate $invoice) => $invoice->invoice()->emitterTaxIdentityId == new Id(7)
        ))->shouldBeCalled()->willReturn(new Id(3232));

        $this->buildUseCase()($this->command);
    }

    public function test_creates_invoice_and_lines(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber("B076546546", new InvoiceNumber("20230000232"))
            ->willReturn(null);
        $receiver = $this->buildTaxIdentity("43186322G");
        $this->taxIdentityRepository
            ->getByUserIdOrFail($this->user->id())
            ->willReturn($receiver);
        $emitter = $this->buildTaxIdentity("B076546546");
        $this->taxIdentityResolver
            ->forBusiness(Argument::any())
            ->willReturn($emitter);
        $useCase = $this->buildUseCase();
        $this->invoiceAggregateRepository
            ->save(Argument::type(InvoiceAggregate::class))
            ->shouldBeCalled()
            ->willReturn(new Id(23));

        $useCase($this->command);
    }
    
    public function test_records_it_paid_when_given_a_paid_date(): void
    {
        $command = new ReceiveInvoiceCommand(
            $this->user,
            "Brewery",
            "Brewery SK",
            "B076546546",
            "Camp Llarg 20",
            "07130",
            "20230000232",
            "",
            "2024-01-06",
            3000_00,
            600_00,
            new \DateTime('2024-01-10'),
        );
        $this->invoiceAggregateRepository->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn($this->buildTaxIdentity("43186322G"));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($this->buildTaxIdentity("B076546546"));
        $this->invoiceAggregateRepository
            ->save(Argument::that(
                fn (InvoiceAggregate $invoice) => $invoice->paidOn() == new \DateTime('2024-01-10')
            ))
            ->shouldBeCalled()
            ->willReturn(new Id(23));

        $this->buildUseCase()($command);
    }

    public function test_creates_expense(): void
    {
        $receiver = $this->buildTaxIdentity("43186322G");
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityRepository
            ->getByUserIdOrFail($this->user->id())
            ->willReturn($receiver);
        $emitter = $this->buildTaxIdentity("B076546546");
        $this->taxIdentityResolver
            ->forBusiness(Argument::any())
            ->willReturn($emitter);
        $this->invoiceAggregateRepository
            ->save(Argument::any())
            ->willReturn(new Id(23));
        $this->expenseRepository
            ->save(Argument::type(Expense::class))
            ->shouldBeCalled();
        $useCase = $this->buildUseCase();

        $useCase($this->command);
    }
    
    private function buildUseCase(): ReceiveInvoiceUseCase
    {
        return new ReceiveInvoiceUseCase(
            $this->taxIdentityRepository->reveal(),
            $this->taxIdentityResolver->reveal(),
            $this->invoiceAggregateRepository->reveal(),
            $this->expenseRepository->reveal(),
        );
    }

    private function buildTaxIdentity(string $string): TaxIdentity
    {
        return new TaxIdentity(
            new Id(1),
            "Business",
            $string,
            $string,
            new Address("Street", "07001")
        );
    }
}