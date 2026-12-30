<?php

namespace Test\Unit\Application\UseCase;

use App\Application\DTO\ExposableInvoices;
use App\Application\UseCase\GetInvoices\GetInvoicesCommand;
use App\Application\UseCase\GetInvoices\GetInvoicesUseCase;
use App\Domain\Criteria\InvoiceCriteria;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceDirection;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class GetInvoicesUseCaseTest extends TestCase
{
    use ProphecyTrait;
    
    private $invoiceRepository;
    private $businessRepository;
    private $transactionRepository;
    private TaxIdentity $ownTaxIdentity;
    private TaxIdentity $customerTaxIdentity;
    private TaxIdentity $supplierTaxIdentity;

    public function setUp(): void
    {
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->businessRepository->findByTaxIdentityIds(Argument::cetera())->willReturn([]);
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->transactionRepository->findByInvoiceIds(Argument::cetera())->willReturn([]);
        $this->ownTaxIdentity = new TaxIdentity(new Id(1), 'Moixa Brewing SL', 'B12345678', new Address('C Major 1', '07001'));
        $this->customerTaxIdentity = new TaxIdentity(new Id(2), 'Jaume Pons', '43186666T', new Address('C Major 23', '07001'));
        $this->supplierTaxIdentity = new TaxIdentity(new Id(3), 'Sullerica SL', 'B07654654', new Address('Camp Llarg 20', '07130'));
        $this->businessRepository->findOwn(new Id(1))
            ->willReturn(new Business(new Id(10), new Id(1), 'Moixa', $this->ownTaxIdentity));
    }

    public function test_the_counterparty_is_the_customer_of_an_emitted_invoice_and_the_supplier_of_a_received_one(): void
    {
        $this->invoiceRepository->getByCriteria(Argument::any())->willReturn([
            $this->fullInvoice(31, $this->ownTaxIdentity, $this->customerTaxIdentity),
            $this->fullInvoice(32, $this->supplierTaxIdentity, $this->ownTaxIdentity),
        ]);
        $this->businessRepository->findByTaxIdentityIds(
            new Id(1),
            [new Id(1), new Id(2), new Id(3), new Id(1)],
        )->willReturn([
            1 => new Business(new Id(10), new Id(1), 'Moixa', $this->ownTaxIdentity),
            2 => new Business(new Id(20), new Id(1), 'Atomic Garden', $this->customerTaxIdentity),
            3 => new Business(new Id(30), new Id(1), 'Sullerica', $this->supplierTaxIdentity),
        ]);

        $invoices = ($this->buildUseCase())(new GetInvoicesCommand(new Id(1)))->__toArray();

        $this->assertSame([20, 'Atomic Garden'], [$invoices[0]['counterparty_id'], $invoices[0]['counterparty_name']]);
        $this->assertSame([30, 'Sullerica'], [$invoices[1]['counterparty_id'], $invoices[1]['counterparty_name']]);
    }

    public function test_a_simplified_invoice_has_no_counterparty_and_shows_the_income_it_is_booked_as(): void
    {
        $this->invoiceRepository->getByCriteria(Argument::any())->willReturn([
            new SimplifiedInvoice(
                new Id(40),
                $this->ownTaxIdentity,
                new \DateTime('2026-12-20'),
                [new InvoiceLine('Christmas market', 1, new Money(100_00), new Percentage(21))],
            ),
        ]);
        $this->businessRepository->findByTaxIdentityIds(new Id(1), [new Id(1)])
            ->willReturn([1 => new Business(new Id(10), new Id(1), 'Moixa', $this->ownTaxIdentity)]);
        $this->transactionRepository->findByInvoiceIds(new Id(1), [new Id(40)])->willReturn([
            40 => new Transaction(
                new Id(58),
                new Id(1),
                TransactionDirection::Income,
                new Money(100_00),
                'Christmas market',
                new \DateTime('2026-12-20'),
                new Id(40),
            ),
        ]);

        [$invoice] = ($this->buildUseCase())(new GetInvoicesCommand(new Id(1)))->__toArray();

        $this->assertNull($invoice['counterparty_id']);
        $this->assertNull($invoice['counterparty_name']);
        $this->assertSame(58, $invoice['transaction_id']);
        $this->assertSame('Christmas market', $invoice['concept']);
    }
    
    public function test_calls_repo_with_no_filters(): void
    {
        $command = new GetInvoicesCommand(new Id(1));
        $expectedCriteria = new InvoiceCriteria();
        $expectedCriteria->filterByAccountId(new Id(1));
        $useCase = $this->buildUseCase();

        $this->invoiceRepository
            ->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);


        $useCase($command);
    }
    
    public function test_calls_repo_with_emitter_filter(): void
    {
        $command = new GetInvoicesCommand(
            accountId: new Id(1),
            emitterTaxNumber: "G071923012"
        );
        $expectedCriteria = new InvoiceCriteria();
        $expectedCriteria
            ->filterByAccountId(new Id(1))
            ->filterByEmitterTaxNumber("G071923012");
        $useCase = $this->buildUseCase();

        $this->invoiceRepository
            ->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);

        $useCase($command);
    }
    
    public function test_calls_repo_with_receiver_filter(): void
    {
        $command = new GetInvoicesCommand(
            accountId: new Id(1),
            receiverTaxNumber: "43186322G",
        );
        $expectedCriteria = new InvoiceCriteria();
        $expectedCriteria
            ->filterByAccountId(new Id(1))
            ->filterByReceiverTaxNumber("43186322G");
        $useCase = $this->buildUseCase();

        $this->invoiceRepository
            ->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);
        
        $useCase($command);
    }
    
    public function test_calls_repo_with_from_filter(): void
    {
        $command = new GetInvoicesCommand(
            accountId: new Id(1),
            fromDate: new \DateTime('2024-01-01'),
        );
        $expectedCriteria = new InvoiceCriteria();
        $expectedCriteria->filterByAccountId(new Id(1))
            ->filterByFromDate(new \DateTime('2024-01-01'));
        $useCase = $this->buildUseCase();

        $this->invoiceRepository->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);

        $useCase($command);
    }
    
    public function test_calls_repo_with_to_date_filter(): void
    {
        $command = new GetInvoicesCommand(
            accountId: new Id(1),
            toDate: new \DateTime('2024-09-30'),
        );
        $expectedCriteria = new InvoiceCriteria();
        $expectedCriteria->filterByAccountId(new Id(1))
            ->filterByToDate(new \DateTime('2024-09-30'));
        $useCase = $this->buildUseCase();
        
        $this->invoiceRepository->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);
        
        $useCase($command);
    }
    
    /** @dataProvider paidFilters */
    public function test_calls_repo_with_paid_filter(bool $paid): void
    {
        $command = new GetInvoicesCommand(accountId: new Id(1), paid: $paid);
        $expectedCriteria = (new InvoiceCriteria())->filterByAccountId(new Id(1))->filterByPaid($paid);

        $this->invoiceRepository->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);

        $this->buildUseCase()($command);
    }

    public function paidFilters(): array
    {
        return ['paid' => [true], 'unpaid' => [false]];
    }

    public function test_calls_repo_with_direction_filter(): void
    {
        $command = new GetInvoicesCommand(accountId: new Id(1), direction: InvoiceDirection::Emitted);
        $expectedCriteria = (new InvoiceCriteria())
            ->filterByAccountId(new Id(1))
            ->filterByDirection(InvoiceDirection::Emitted);

        $this->invoiceRepository->getByCriteria($expectedCriteria)
            ->shouldBeCalled()->willReturn([]);

        $this->buildUseCase()($command);
    }

    public function test_returns_exposable_invocies(): void
    {
        $command = new GetInvoicesCommand(new Id(1));
        $this->invoiceRepository->getByCriteria(Argument::any())
            ->willReturn([]);
        $useCase = $this->buildUseCase();
        
        $result = $useCase($command);
        
        self::assertInstanceOf(ExposableInvoices::class, $result);
    }

    private function buildUseCase(): GetInvoicesUseCase
    {
        return new GetInvoicesUseCase(
            $this->invoiceRepository->reveal(),
            $this->businessRepository->reveal(),
            $this->transactionRepository->reveal(),
        );
    }

    private function fullInvoice(int $id, TaxIdentity $emitter, TaxIdentity $receiver): FullInvoice
    {
        return new FullInvoice(
            new Id($id),
            new InvoiceNumber("2026-000$id"),
            $emitter,
            $receiver,
            new \DateTime('2026-11-28'),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
        );
    }
}