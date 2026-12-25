<?php

namespace Test\Unit\Application\UseCase;

use App\Application\Service\TaxIdentityResolver;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceCommand;
use App\Application\UseCase\ReceiveInvoice\ReceiveInvoiceUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Entities\User;
use App\Domain\Exception\InvoiceAlreadyExistsException;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class ReceiveInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private const LINES = [
        ['concept' => "Malt", 'quantity' => 2, 'amount' => 100_00, 'vat_percent' => 10],
        ['concept' => "Labels", 'quantity' => 1, 'amount' => 50_00, 'vat_percent' => 21],
    ];

    private $taxIdentityResolver;
    private $invoiceAggregateRepository;
    private $transactionRepository;
    private User $user;
    private ReceiveInvoiceCommand $command;
    
    public function setUp(): void
    {
        $this->taxIdentityResolver = $this->prophesize(TaxIdentityResolver::class);
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->transactionRepository->save(Argument::any())->willReturn(new Id(1));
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
            "2024-01-06",
            self::LINES,
            ExpenseCategory::Production,
            "Malt and labels for batch 12",
        );
    }

    public function test_fails_if_invoice_already_exists(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(new Id(2), "B076546546", new InvoiceNumber("20230000232"))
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
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn($this->buildTaxIdentity("43186322G"));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($this->buildTaxIdentity("B076546546"));
        $this->invoiceAggregateRepository->save(Argument::any())
            ->willThrow(new InvoiceNumberAlreadyTakenException(new InvoiceNumber("20230000232")));
        $this->transactionRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceAlreadyExistsException::class);

        $this->buildUseCase()($this->command);
    }

    public function test_fails_if_user_has_no_tax_data(): void
    {
        $useCase = $this->buildUseCase();
        $this->taxIdentityResolver
            ->forAccount(new Id(2))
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
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn($this->buildTaxIdentity("43186322G"));

        $this->taxIdentityResolver->forBusiness(new Business(
            new Id(null),
            new Id(2),
            "Brewery",
            new TaxIdentity(
                new Id(null),
                "Brewery SK",
                "B076546546",
                new Address("Camp Llarg 20", "07130"),
            ),
        ))->shouldBeCalledOnce()->willReturn(new TaxIdentity(
            new Id(7),
            "Brewery SK",
            "B076546546",
            new Address("Camp Llarg 20", "07130"),
        ));
        $this->invoiceAggregateRepository->save(Argument::that(
            fn (InvoiceAggregate $invoice) => $invoice->invoice()->emitterTaxIdentityId == new Id(7)
        ))->shouldBeCalled()->willReturn(new Id(3232));

        $this->buildUseCase()($this->command);
    }

    public function test_creates_the_invoice_with_its_lines(): void
    {
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(new Id(2), "B076546546", new InvoiceNumber("20230000232"))
            ->willReturn(null);
        $receiver = $this->buildTaxIdentity("43186322G");
        $this->taxIdentityResolver
            ->forAccount(new Id(2))
            ->willReturn($receiver);
        $emitter = $this->buildTaxIdentity("B076546546");
        $this->taxIdentityResolver
            ->forBusiness(Argument::any())
            ->willReturn($emitter);
        $useCase = $this->buildUseCase();
        $this->invoiceAggregateRepository
            ->save(Argument::that(fn (InvoiceAggregate $invoice) => $invoice->invoiceLines() == [
                new InvoiceLine("Malt", 2, new Money(100_00), new Percentage(10)),
                new InvoiceLine("Labels", 1, new Money(50_00), new Percentage(21)),
            ]))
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
            "2024-01-06",
            self::LINES,
            ExpenseCategory::Production,
            "Malt and labels for batch 12",
            new \DateTime('2024-01-10'),
        );
        $this->invoiceAggregateRepository->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityResolver->forAccount(new Id(2))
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

    public function test_creates_an_expense_of_the_base_amount_with_its_concept_and_category(): void
    {
        $this->givenTheInvoiceIsSavedWithId(23);
        $this->transactionRepository
            ->save(Argument::that(
                fn (Transaction $transaction) => $transaction->direction === TransactionDirection::Expense
                    && $transaction->amount == new Money(250_00)
                    && $transaction->description === "Malt and labels for batch 12"
                    && $transaction->invoiceId == new Id(23)
                    && $transaction->category === ExpenseCategory::Production
                    && $transaction->deductibility == new Deductibility(true)
            ))
            ->shouldBeCalled()
            ->willReturn(new Id(7));

        $expenseId = $this->buildUseCase()($this->command);

        $this->assertEquals(new Id(7), $expenseId);
    }

    public function test_the_expense_is_deductible_or_not_as_given(): void
    {
        $this->givenTheInvoiceIsSavedWithId(23);
        $this->transactionRepository
            ->save(Argument::that(
                fn (Transaction $transaction) => $transaction->deductibility == new Deductibility(false, 'Personal use')
            ))
            ->shouldBeCalled()
            ->willReturn(new Id(7));
        $command = new ReceiveInvoiceCommand(
            $this->user,
            "Brewery",
            "Brewery SK",
            "B076546546",
            "Camp Llarg 20",
            "07130",
            "20230000232",
            "2024-01-06",
            self::LINES,
            ExpenseCategory::Production,
            "Malt and labels for batch 12",
            deductibility: new Deductibility(false, 'Personal use'),
        );

        $this->buildUseCase()($command);
    }

    private function givenTheInvoiceIsSavedWithId(int $id): void
    {
        $receiver = $this->buildTaxIdentity("43186322G");
        $this->invoiceAggregateRepository
            ->findByEmitterTaxNumberAndInvoiceNumber(Argument::cetera())
            ->willReturn(null);
        $this->taxIdentityResolver
            ->forAccount(new Id(2))
            ->willReturn($receiver);
        $emitter = $this->buildTaxIdentity("B076546546");
        $this->taxIdentityResolver
            ->forBusiness(Argument::any())
            ->willReturn($emitter);
        $this->invoiceAggregateRepository
            ->save(Argument::any())
            ->willReturn(new Id($id));
    }
    
    private function buildUseCase(): ReceiveInvoiceUseCase
    {
        return new ReceiveInvoiceUseCase(
            $this->taxIdentityResolver->reveal(),
            $this->invoiceAggregateRepository->reveal(),
            $this->transactionRepository->reveal(),
        );
    }

    private function buildTaxIdentity(string $string): TaxIdentity
    {
        return new TaxIdentity(
            new Id(1),
            $string,
            $string,
            new Address("Street", "07001")
        );
    }
}