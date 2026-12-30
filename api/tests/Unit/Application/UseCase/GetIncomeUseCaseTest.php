<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetIncome\GetIncomeCommand;
use App\Application\UseCase\GetIncome\GetIncomeUseCase;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\TransactionNotFoundException;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;
use App\Domain\ValueObject\TransactionInvoice;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class GetIncomeUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;
    private $invoiceRepository;
    private $businessRepository;

    public function setUp(): void
    {
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
    }

    public function test_returns_the_income_of_the_account(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            TransactionDirection::Income,
            new Money(300_00),
            'Grant',
            new \DateTime('2026-12-20'),
        ));

        $income = $this->buildUseCase()(new GetIncomeCommand(new Id(2), new Id(7)));

        $this->assertSame(7, $income['id']);
        $this->assertSame('Grant', $income['description']);
        $this->assertNull($income['invoice']);
    }

    public function test_returns_a_simplified_invoice_whole_with_its_income(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            TransactionDirection::Income,
            new Money(595_04),
            'Christmas market',
            new \DateTime('2026-12-20'),
            new Id(40),
            new TransactionInvoice(null, null, new \DateTime('2026-12-20'), new Money(104_96), new Money(700_00)),
        ));
        $this->invoiceRepository->findById(new Id(2), new Id(40))->willReturn(new SimplifiedInvoice(
            new Id(40),
            new TaxIdentity(new Id(5), 'Cervesera SL', 'B07654321', new Address('Camp Llarg 20', '07130')),
            new \DateTime('2026-12-20'),
            [
                new InvoiceLine('Drinks', 1, new Money(413_22), new Percentage(21)),
                new InvoiceLine('Food', 1, new Money(181_82), new Percentage(10)),
            ],
        ));

        $income = $this->buildUseCase()(new GetIncomeCommand(new Id(2), new Id(7)));

        $invoice = $income['invoice'];
        $this->assertSame('simplified', $invoice['kind']);
        $this->assertNull($invoice['invoice_number']);
        $this->assertNull($invoice['receiver_tax_name']);
        $this->assertSame(['Drinks', 'Food'], array_column($invoice['lines'], 'concept'));
        $this->assertSame([86_78, 18_18], array_column($invoice['lines'], 'vat_amount_cents'));
        $this->assertSame(700_00, $invoice['total_amount_cents']);
        $this->assertNull($invoice['counterparty_name']);
        $this->assertSame(7, $invoice['transaction_id']);
        $this->assertSame('Christmas market', $invoice['concept']);
    }

    public function test_the_invoice_of_an_income_names_its_customer(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            TransactionDirection::Income,
            new Money(37_50),
            'invoice 2026-00001',
            new \DateTime('2026-11-28'),
            new Id(9),
        ));
        $customerTaxIdentity = new TaxIdentity(new Id(6), 'Jaume Pons', '43186666T', new Address('C Major 23', '07001'));
        $this->invoiceRepository->findById(new Id(2), new Id(9))->willReturn(new FullInvoice(
            new Id(9),
            new InvoiceNumber('2026-00001'),
            new TaxIdentity(new Id(5), 'Cervesera SL', 'B07654321', new Address('Camp Llarg 20', '07130')),
            $customerTaxIdentity,
            new \DateTime('2026-11-28'),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
        ));
        $this->businessRepository->findByTaxIdentityId(new Id(2), new Id(6))
            ->willReturn(new Business(new Id(31), new Id(2), 'Atomic Garden', $customerTaxIdentity));

        $invoice = $this->buildUseCase()(new GetIncomeCommand(new Id(2), new Id(7)))['invoice'];

        $this->assertSame('2026-00001', $invoice['invoice_number']);
        $this->assertSame(31, $invoice['counterparty_id']);
        $this->assertSame('Atomic Garden', $invoice['counterparty_name']);
    }

    public function test_an_expense_is_not_an_income(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            TransactionDirection::Expense,
            new Money(300_00),
            'Rent',
            new \DateTime('2026-12-20'),
            category: ExpenseCategory::Fixed,
        ));

        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Income 7 not found');

        $this->buildUseCase()(new GetIncomeCommand(new Id(2), new Id(7)));
    }

    public function test_fails_when_the_account_has_no_such_income(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);

        $this->expectException(TransactionNotFoundException::class);

        $this->buildUseCase()(new GetIncomeCommand(new Id(2), new Id(7)));
    }

    private function buildUseCase(): GetIncomeUseCase
    {
        return new GetIncomeUseCase(
            $this->transactionRepository->reveal(),
            $this->invoiceRepository->reveal(),
            $this->businessRepository->reveal(),
        );
    }
}
