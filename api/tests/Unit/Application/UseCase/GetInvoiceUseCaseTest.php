<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetInvoice\GetInvoiceCommand;
use App\Application\UseCase\GetInvoice\GetInvoiceUseCase;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Entities\Business;
use App\Domain\Entities\Transaction;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class GetInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceRepository;
    private $businessRepository;
    private $transactionRepository;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->transactionRepository->findByInvoiceIds(Argument::cetera())->willReturn([]);
    }

    public function test_fails_when_invoice_is_not_from_the_account(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willThrow(new InvoiceNotFoundException('2026-00001'));

        $this->expectException(InvoiceNotFoundException::class);

        $this->buildUseCase()(new GetInvoiceCommand(new Id(22), '2026-00001'));
    }

    public function test_returns_invoice_with_its_lines(): void
    {
        $customerTaxIdentity = new TaxIdentity(new Id(2), "Jaume Pons", "43186666T", new Address("C Major 23", "07001"));
        $this->invoiceRepository->findByAccountIdAndNumber(
            Argument::that(fn (Id $id) => $id->getInt() === 22),
            Argument::that(fn (InvoiceNumber $number) => $number->number === '2026-00001'),
        )->willReturn(new FullInvoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new TaxIdentity(new Id(1), "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            $customerTaxIdentity,
            new \DateTime('2026-11-28'),
            [
                new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21), new Percentage(5.2)),
                new InvoiceLine('Exempt course', 1, new Money(5000), new Percentage(0)),
            ],
        ));
        $this->businessRepository->findByTaxIdentityId(new Id(22), new Id(2))
            ->willReturn(new Business(new Id(31), new Id(22), "Atomic Garden", $customerTaxIdentity));
        $this->transactionRepository->findByInvoiceIds(new Id(22), [new Id(9)])->willReturn([9 => new Transaction(
            new Id(87),
            new Id(22),
            TransactionDirection::Income,
            new Money(8750),
            "invoice 2026-00001",
            new \DateTime('2026-11-28'),
            new Id(9),
        )]);

        $invoice = $this->buildUseCase()(new GetInvoiceCommand(new Id(22), '2026-00001'));

        $this->assertSame('2026-00001', $invoice['invoice_number']);
        $this->assertSame('Atomic Garden', $invoice['counterparty_name']);
        $this->assertSame(31, $invoice['counterparty_id']);
        $this->assertSame(87, $invoice['transaction_id']);
        $this->assertSame(8750, $invoice['base_amount_cents']);
        $this->assertSame(195, $invoice['equivalence_surcharge_amount_cents']);
        $this->assertSame('1.95 €', $invoice['equivalence_surcharge_amount']);
        $this->assertSame([
            [
                'concept' => 'Capsa',
                'quantity' => 3,
                'unit_price_cents' => 1250,
                'vat_percent' => 21.0,
                'base_amount_cents' => 3750,
                'vat_amount_cents' => 788,
                'equivalence_surcharge_percent' => 5.2,
                'equivalence_surcharge_amount_cents' => 195,
                'total_amount_cents' => 4733,
            ],
            [
                'concept' => 'Exempt course',
                'quantity' => 1,
                'unit_price_cents' => 5000,
                'vat_percent' => 0.0,
                'base_amount_cents' => 5000,
                'vat_amount_cents' => 0,
                'equivalence_surcharge_percent' => 0.0,
                'equivalence_surcharge_amount_cents' => 0,
                'total_amount_cents' => 5000,
            ],
        ], $invoice['lines']);
    }

    private function buildUseCase(): GetInvoiceUseCase
    {
        return new GetInvoiceUseCase(
            $this->invoiceRepository->reveal(),
            $this->businessRepository->reveal(),
            $this->transactionRepository->reveal(),
        );
    }
}
