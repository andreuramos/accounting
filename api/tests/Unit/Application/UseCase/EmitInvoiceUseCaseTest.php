<?php

namespace Test\Unit\Application\UseCase;

use App\Application\Service\TaxIdentityResolver;
use App\Application\Service\EventPublisherInterface;
use App\Application\UseCase\EmitInvoice\EmitInvoiceCommand;
use App\Application\UseCase\EmitInvoice\EmitInvoiceUseCase;
use App\Application\UseCase\EmitInvoice\InvoiceNumberGenerator;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Entities\User;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\Exception\InvoiceNumberAlreadyTakenException;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TaxDataAggregateRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\FakeUnitOfWork;

class EmitInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;
    private $taxIdentityResolver;
    private $taxDataAggregateRepository;
    private $invoiceRepository;
    private $invoiceNumberGenerator;
    private $eventPublisher;
    private FakeUnitOfWork $unitOfWork;
    private User $user;

    public function setUp(): void
    {
        $this->unitOfWork = new FakeUnitOfWork();
        parent::setUp();
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->taxIdentityResolver = $this->prophesize(TaxIdentityResolver::class);
        $this->taxDataAggregateRepository = $this->prophesize(TaxDataAggregateRepositoryInterface::class);
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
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
            ... $this->generateTaxData(),
        );
        $incomeId = new Id(123);
        $this->transactionRepository->save(Argument::type(Transaction::class))
            ->willReturn($incomeId);
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willThrow(TaxIdentityNotFoundException::class);

        $this->expectException(TaxIdentityNotFoundException::class);

        $useCase($command);
    }

    public function test_creates_an_income(): void
    {
        $useCase = $this->buildUseCase();
        $incomeId = new Id(1234);
        $taxNumber = "B071892093";
        $this->transactionRepository->save(Argument::that(
            fn (Transaction $transaction) => $transaction->direction === TransactionDirection::Income
        ))
            ->shouldBeCalled()
            ->willReturn($incomeId);
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(
                new Id(1), ...$this->generateTaxData()
            ));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(
                new Id(2), ...$this->generateTaxData()
            ));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber("1230"));
        $this->invoiceRepository
            ->save(Argument::type(FullInvoice::class))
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
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(new Id(2), ...$this->generateTaxData()));
        $receiver = new TaxIdentity(new Id(7), ...$this->generateTaxData());

        $this->taxIdentityResolver->forBusiness(new Business(
            new Id(null),
            new Id(2),
            "My Business",
            new TaxIdentity(
                new Id(null),
                "My Business SL",
                "B071892093",
                new Address("Fake st 123", "07001"),
            ),
            Language::Catalan,
        ))->shouldBeCalledOnce()->willReturn($receiver);
        $this->invoiceRepository->save(Argument::that(
            fn (FullInvoice $invoice) => $invoice->receiver->id == new Id(7)
        ))->shouldBeCalled()->willReturn(new Id(9));

        $this->buildUseCase()($this->emitCommand(Language::Catalan));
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
        $this->transactionRepository->save(Argument::type(Transaction::class))
            ->willReturn($incomeId);
        $receiverTaxIdentity = new TaxIdentity(
            new Id(1),
            ...$this->generateTaxData(),
        );
        $userTaxIdentity = new TaxIdentity(
            new Id(2),
            ...$this->generateTaxData(),
        );
        $invoiceNumber = new InvoiceNumber('20230001');
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn($userTaxIdentity);
        $this->invoiceNumberGenerator->__invoke(new Id(2))
            ->willReturn($invoiceNumber);

        $this->invoiceRepository
            ->save(Argument::type(FullInvoice::class))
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
        $this->transactionRepository->save(Argument::type(Transaction::class))
            ->willReturn(new Id(123));
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), ...$this->generateTaxData()));
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(new Id(2), ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));

        $this->invoiceRepository
            ->save(Argument::that(
                fn (FullInvoice $invoice) => $invoice->date->format('Y-m-d') === '2023-06-29'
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
            ->willReturn(new TaxIdentity(new Id(1), ...$this->generateTaxData()));
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(new Id(2), ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));
        $this->invoiceRepository->save(Argument::any())->willReturn(new Id(9));

        // 3 x 10.00 + 2 x 2.50, VAT excluded
        $this->transactionRepository->save(Argument::that(
            fn (Transaction $income) => $income->amount->amountCents === 3500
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
            ->willReturn(new TaxIdentity(new Id(1), ...$this->generateTaxData()));
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(new Id(2), ...$this->generateTaxData()));
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('20230001'));

        // 3 x 10.00 at 5.2%; the second line defaults to no surcharge
        $this->invoiceRepository->save(Argument::that(
            fn (FullInvoice $invoice) => $invoice->equivalenceSurchargeAmount->amountCents === 156
                && $invoice->lines[1]->equivalence_surcharge_percentage->value === 0.0
        ))->shouldBeCalled()->willReturn(new Id(9));
        $this->transactionRepository->save(Argument::that(
            fn (Transaction $income) => $income->amount->amountCents === 3500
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
        $this->transactionRepository->save(Argument::type(Transaction::class))
            ->willReturn($incomeId);
        $receiverTaxIdentity = new TaxIdentity(
            new Id(1),
            ...$this->generateTaxData(),
        );
        $userTaxIdentity = new TaxIdentity(
            new Id(2),
            ...$this->generateTaxData(),
        );
        $invoiceNumber = new InvoiceNumber('20230001');
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn($receiverTaxIdentity);
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn($userTaxIdentity);
        $this->invoiceNumberGenerator->__invoke(new Id(2))
            ->willReturn($invoiceNumber);
        $this->invoiceRepository->save(Argument::any())
            ->willReturn(new Id(7));
        
        $this->eventPublisher->publish(Argument::type(InvoiceEmittedEvent::class))
            ->shouldBeCalled();
        
        $useCase($command);
    }

    public function test_saves_in_one_unit_of_work_and_publishes_once_it_is_done(): void
    {
        $this->givenTaxIdentitiesExist();
        $this->invoiceNumberGenerator->__invoke(Argument::any())->willReturn(new InvoiceNumber('2023-00001'));
        $unitOfWork = $this->unitOfWork;
        $steps = [];
        $this->invoiceRepository->save(Argument::any())->will(function () use ($unitOfWork, &$steps) {
            $steps[] = ['invoice', $unitOfWork->isRunning];
            return new Id(9);
        });
        $this->transactionRepository->save(Argument::any())->will(function () use ($unitOfWork, &$steps) {
            $steps[] = ['income', $unitOfWork->isRunning];
            return new Id(1);
        });
        $this->eventPublisher->publish(Argument::any())->will(function () use ($unitOfWork, &$steps) {
            $steps[] = ['event', $unitOfWork->isRunning];
        });

        $this->buildUseCase()($this->emitCommand());

        $this->assertSame([['invoice', true], ['income', true], ['event', false]], $steps);
        $this->assertSame(1, $this->unitOfWork->timesRun);
    }

    public function test_retries_with_a_new_number_when_the_number_is_taken(): void
    {
        $this->givenTaxIdentitiesExist();
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->willReturn(new InvoiceNumber('2023-00001'), new InvoiceNumber('2023-00002'));
        $this->invoiceRepository->save(Argument::any())->will(function (array $arguments) {
            $number = $arguments[0]->number;
            if ('2023-00001' === $number->number) {
                throw new InvoiceNumberAlreadyTakenException($number);
            }

            return new Id(9);
        });
        $this->transactionRepository->save(Argument::that(
            fn (Transaction $income) => $income->invoiceId == new Id(9)
        ))->shouldBeCalledOnce()->willReturn(new Id(1));

        $result = $this->buildUseCase()($this->emitCommand());

        $this->assertEquals(new InvoiceNumber('2023-00002'), $result);
        $this->assertSame(2, $this->unitOfWork->timesRun);
    }

    public function test_gives_up_when_every_number_is_taken(): void
    {
        $this->givenTaxIdentitiesExist();
        $this->invoiceNumberGenerator->__invoke(Argument::any())
            ->shouldBeCalledTimes(EmitInvoiceUseCase::NUMBERING_ATTEMPTS)
            ->willReturn(new InvoiceNumber('2023-00001'));
        $this->invoiceRepository->save(Argument::any())
            ->willThrow(new InvoiceNumberAlreadyTakenException(new InvoiceNumber('2023-00001')));
        $this->transactionRepository->save(Argument::any())->shouldNotBeCalled();
        $this->eventPublisher->publish(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceNumberAlreadyTakenException::class);

        $this->buildUseCase()($this->emitCommand());
    }

    private function givenTaxIdentitiesExist(): void
    {
        $this->taxIdentityResolver->forBusiness(Argument::any())
            ->willReturn(new TaxIdentity(new Id(1), ...$this->generateTaxData()));
        $this->taxIdentityResolver->forAccount(new Id(2))
            ->willReturn(new TaxIdentity(new Id(2), ...$this->generateTaxData()));
    }

    private function givenInvoiceIsSaved(): void
    {
        $this->invoiceNumberGenerator->__invoke(Argument::any())->willReturn(new InvoiceNumber('2023-00001'));
        $this->invoiceRepository->save(Argument::any())->willReturn(new Id(9));
        $this->transactionRepository->save(Argument::any())->willReturn(new Id(1));
    }

    private function emitCommand(?Language $customerLanguage = null): EmitInvoiceCommand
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
            $customerLanguage,
        );
    }

    private function buildUseCase(): EmitInvoiceUseCase
    {
        return new EmitInvoiceUseCase(
            $this->transactionRepository->reveal(),
            $this->taxIdentityResolver->reveal(),
            $this->invoiceNumberGenerator->reveal(),
            $this->invoiceRepository->reveal(),
            $this->eventPublisher->reveal(),
            $this->unitOfWork,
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
