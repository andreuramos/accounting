<?php

namespace Test\Unit\Application\UseCase;

use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\EventPublisherInterface;
use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Application\UseCase\EmitInvoice\InvoiceNumberGenerator;
use App\Domain\Entities\Business;
use App\Domain\Entities\Income;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\User;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\IncomeRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Repository\TaxDataAggregateRepositoryInterface;
use App\Domain\Repository\TaxIdentityRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class EmitInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $incomeRepository;
    private $taxIdentityRepository;
    private $taxIdentityResolver;
    private $taxDataAggregateRepository;
    private $invoiceAggregateRepository;
    private $invoiceNumberGenerator;
    private $eventPublisher;
    private User $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->incomeRepository = $this->prophesize(IncomeRepositoryInterface::class);
        $this->taxIdentityRepository = $this->prophesize(TaxIdentityRepositoryInterface::class);
        $this->taxIdentityResolver = $this->prophesize(TaxIdentityResolver::class);
        $this->taxDataAggregateRepository = $this->prophesize(TaxDataAggregateRepositoryInterface::class);
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->invoiceNumberGenerator = $this->prophesize(InvoiceNumberGenerator::class);
        $this->eventPublisher = $this->prophesize(EventPublisherInterface::class);
        $this->user = new User(new Id(1), new Email('a@b.com'), "");
        $this->user->setAccountId(new Id(2));
    }

    public function test_fails_if_user_has_no_tax_data()
    {
        $useCase = $this->buildUseCase();
        $taxNumber = "B071892093";
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );
        $receiverTaxIdentity = new TaxIdentity(
            new Id(1),
            "Receiver Company",
            ... $this->generateTaxData(),
        );
        $incomeId = new Id(123);
        $this->incomeRepository->save(Argument::type(Income::class))
            ->willReturn($incomeId);
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willThrow(TaxIdentityNotFoundException::class);

        $this->expectException(TaxIdentityNotFoundException::class);

        $useCase($command);
    }

    public function test_creates_an_income(): void
    {
        $useCase = $this->buildUseCase();
        $incomeId = new Id(1234);
        $taxNumber = "B071892093";
        $this->incomeRepository->save(Argument::type(Income::class))
            ->shouldBeCalled()
            ->willReturn($incomeId);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(
                new Id(1), "company", ...$this->generateTaxData()
            ));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(
                new Id(2), 'customer', ...$this->generateTaxData()
            ));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber("1230"));
        $this->invoiceAggregateRepository
            ->save(Argument::type(InvoiceAggregate::class))
            ->willReturn(new Id(8));
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );

        $useCase($command);
    }

    public function test_the_receiver_is_the_business_in_the_command(): void
    {
        $this->givenInvoiceIsSaved();
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(new Id(2), "Emitter", ...$this->generateTaxData()));
        $receiver = new TaxIdentity(new Id(7), "Receiver", ...$this->generateTaxData());

        $this->taxIdentityResolver->forBusiness(Argument::that(
            fn (Business $business) => $business->id == new Id(null)
                && $business->accountId == new Id(2)
                && $business->name === "My Business"
                && $business->taxName === "My Business SL"
                && $business->taxNumber === "B071892093"
                && $business->taxAddress == new Address("Fake st 123", "07001")
        ))->shouldBeCalledOnce()->willReturn($receiver);
        $this->invoiceAggregateRepository->save(Argument::that(
            fn (InvoiceAggregate $invoice) => $invoice->invoice()->receiverTaxIdentityId == new Id(7)
        ))->shouldBeCalled()->willReturn(new Id(9));

        $this->buildUseCase()($this->emitCommand());
    }

    public function test_creates_invoice_with_tax_identity_id()
    {
        $useCase = $this->buildUseCase();
        $incomeId = new Id(123);
        $taxNumber = "B071892093";
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );
        $this->incomeRepository->save(Argument::type(Income::class))
            ->willReturn($incomeId);
        $receiverTaxIdentity = new TaxIdentity(
            new Id(1),
            "Receiver Company",
            ...$this->generateTaxData(),
        );
        $userTaxIdentity = new TaxIdentity(
            new Id(2),
            "Emitter Company",
            ...$this->generateTaxData(),
        );
        $invoiceNumber = new InvoiceNumber('20230001');
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn($userTaxIdentity);
        $this->invoiceNumberGenerator->__invoke($userTaxIdentity)
            ->willReturn($invoiceNumber);

        $this->invoiceAggregateRepository
            ->save(Argument::type(InvoiceAggregate::class))
            ->shouldBeCalled();

        $response = $useCase($command);

        $this->assertEquals($invoiceNumber, $response);
    }
    
    public function test_creates_invoice_with_command_date(): void
    {
        $useCase = $this->buildUseCase();
        $taxNumber = "B071892093";
        $date = date_create('2023-06-29');
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            $date,
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );
        $this->incomeRepository->save(Argument::type(Income::class))
            ->willReturn(new Id(123));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), "Receiver", ...$this->generateTaxData()));
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(new Id(2), "Emitter", ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));

        $this->invoiceAggregateRepository
            ->save(Argument::that(
                fn (InvoiceAggregate $aggregate) =>
                    $aggregate->invoiceDate()->format('Y-m-d') === '2023-06-29'
            ))
            ->shouldBeCalled()
            ->willReturn(new Id(9));

        $useCase($command);
    }

    public function test_income_is_the_invoice_base_amount(): void
    {
        $useCase = $this->buildUseCase();
        $taxNumber = "B071892093";
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [
                ['amount' => 1000, 'quantity' => 3, 'concept' => "this", 'vat_percent' => 21],
                ['amount' => 250, 'quantity' => 2, 'concept' => "that", 'vat_percent' => 0],
            ],
        );
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), "Receiver", ...$this->generateTaxData()));
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(new Id(2), "Emitter", ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));
        $this->invoiceAggregateRepository->save(Argument::any())->willReturn(new Id(9));

        // 3 x 10.00 + 2 x 2.50, VAT excluded
        $this->incomeRepository->save(Argument::that(
            fn (Income $income) => $income->amount->amountCents === 3500
        ))->shouldBeCalled()->willReturn(new Id(1));

        $useCase($command);
    }

    public function test_lines_carry_their_equivalence_surcharge_and_income_stays_the_base(): void
    {
        $useCase = $this->buildUseCase();
        $taxNumber = "B071892093";
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [
                [
                    'amount' => 1000,
                    'quantity' => 3,
                    'concept' => "this",
                    'vat_percent' => 21,
                    'equivalence_surcharge_percent' => 5.2,
                ],
                ['amount' => 250, 'quantity' => 2, 'concept' => "that", 'vat_percent' => 21],
            ],
        );
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), "Receiver", ...$this->generateTaxData()));
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(new Id(2), "Emitter", ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));

        // 3 x 10.00 at 5.2%; the second line defaults to no surcharge
        $this->invoiceAggregateRepository->save(Argument::that(
            fn (InvoiceAggregate $invoice) => $invoice->equivalenceSurchargeAmount()->amountCents === 156
                && $invoice->invoiceLines()[1]->equivalence_surcharge_percentage->value === 0.0
        ))->shouldBeCalled()->willReturn(new Id(9));
        $this->incomeRepository->save(Argument::that(
            fn (Income $income) => $income->amount->amountCents === 3500
        ))->shouldBeCalled()->willReturn(new Id(1));

        $useCase($command);
    }

    public function test_event_published(): void
    {
        $useCase = $this->buildUseCase();
        $incomeId = new Id(123);
        $taxNumber = "B071892093";
        $command = new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            $taxNumber,
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );
        $this->incomeRepository->save(Argument::type(Income::class))
            ->willReturn($incomeId);
        $receiverTaxIdentity = new TaxIdentity(
            new Id(1),
            "Receiver Company",
            ...$this->generateTaxData(),
        );
        $userTaxIdentity = new TaxIdentity(
            new Id(2),
            "Emitter Company",
            ...$this->generateTaxData(),
        );
        $invoiceNumber = new InvoiceNumber('20230001');
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn($userTaxIdentity);
        $this->invoiceNumberGenerator->__invoke($userTaxIdentity)
            ->willReturn($invoiceNumber);
        $this->invoiceAggregateRepository->save(Argument::any())
            ->willReturn(new Id(7));
        
        $this->eventPublisher->publish(Argument::type(InvoiceEmittedEvent::class))
            ->shouldBeCalled();
        
        $useCase($command);
    }

    public function test_retries_with_a_new_number_when_the_number_is_taken(): void
    {
        $this->givenTaxIdentitiesExist();
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('2023-00001'), new InvoiceNumber('2023-00002'));
        $this->invoiceAggregateRepository->save(Argument::any())->will(function (array $arguments) {
            $number = $arguments[0]->invoiceNumber();
            if ('2023-00001' === $number->number) {
                throw new InvoiceNumberAlreadyTakenException($number);
            }

            return new Id(9);
        });
        $this->incomeRepository->save(Argument::that(
            fn (Income $income) => $income->invoiceId == new Id(9)
        ))->shouldBeCalledOnce()->willReturn(new Id(1));

        $result = $this->buildUseCase()($this->emitCommand());

        $this->assertEquals(new InvoiceNumber('2023-00002'), $result);
    }

    public function test_gives_up_when_every_number_is_taken(): void
    {
        $this->givenTaxIdentitiesExist();
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->shouldBeCalledTimes(EmitInvoiceUseCase::NUMBERING_ATTEMPTS)
            ->willReturn(new InvoiceNumber('2023-00001'));
        $this->invoiceAggregateRepository->save(Argument::any())
            ->willThrow(new InvoiceNumberAlreadyTakenException(new InvoiceNumber('2023-00001')));
        $this->incomeRepository->save(Argument::any())->shouldNotBeCalled();
        $this->eventPublisher->publish(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceNumberAlreadyTakenException::class);

        $this->buildUseCase()($this->emitCommand());
    }

    private function givenTaxIdentitiesExist(): void
    {
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), "Receiver", ...$this->generateTaxData()));
        $this->taxIdentityRepository->getByUserIdOrFail($this->user->id())
            ->willReturn(new TaxIdentity(new Id(2), "Emitter", ...$this->generateTaxData()));
    }

    private function givenInvoiceIsSaved(): void
    {
        $this->invoiceNumberGenerator->__invoke(Argument::any())->willReturn(new InvoiceNumber('2023-00001'));
        $this->invoiceAggregateRepository->save(Argument::any())->willReturn(new Id(9));
        $this->incomeRepository->save(Argument::any())->willReturn(new Id(1));
    }

    private function emitCommand(): EmitInvoiceCommand
    {
        return new EmitInvoiceCommand(
            $this->user,
            "My Business",
            "My Business SL",
            "B071892093",
            "Fake st 123",
            "07001",
            date_create('2023-06-29'),
            [['amount' => 10, 'quantity' => 2, 'concept' => "this", 'vat_percent' => 21]],
        );
    }

    private function buildUseCase(): EmitInvoiceUseCase
    {
        return new EmitInvoiceUseCase(
            $this->incomeRepository->reveal(),
            $this->taxIdentityRepository->reveal(),
            $this->taxIdentityResolver->reveal(),
            $this->invoiceNumberGenerator->reveal(),
            $this->invoiceAggregateRepository->reveal(),
            $this->eventPublisher->reveal(),
        );
    }

    private function generateTaxData(): array
    {
        return [
            "brand " . random_int(0, 100),
            "B" . random_int(1000000,9999999),
            new Address("Fake street", "07013")
        ];
    }
}
