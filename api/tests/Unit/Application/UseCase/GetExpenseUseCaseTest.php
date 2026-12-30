<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetExpense\GetExpenseCommand;
use App\Application\UseCase\GetExpense\GetExpenseUseCase;
use App\Domain\Entities\Attachment;
use App\Domain\Entities\Business;
use App\Domain\Entities\FullInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\ExpenseNotFoundException;
use App\Domain\Repository\AttachmentRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\AttachmentType;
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

class GetExpenseUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $transactionRepository;
    private $invoiceRepository;
    private $attachmentRepository;
    private $businessRepository;

    public function setUp(): void
    {
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->attachmentRepository = $this->prophesize(AttachmentRepositoryInterface::class);
        $this->attachmentRepository->findByTransaction(new Id(2), new Id(7))->willReturn([]);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
    }

    public function test_returns_the_expense_of_the_account(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Expense));

        $expense = $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));

        $this->assertSame(7, $expense['id']);
        $this->assertSame('Rent', $expense['description']);
        $this->assertSame('fixed', $expense['category']);
        $this->assertNull($expense['invoice']);
        $this->assertSame([], $expense['attachments']);
    }

    public function test_lists_the_attachments_of_the_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Expense));
        $this->attachmentRepository->findByTransaction(new Id(2), new Id(7))->willReturn([
            new Attachment(new Id(31), new Id(2), new Id(7), 'ticket.jpg', AttachmentType::Jpeg, 2048),
        ]);

        $expense = $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));

        $this->assertSame(
            [['id' => 31, 'filename' => 'ticket.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 2048]],
            $expense['attachments'],
        );
    }

    public function test_returns_the_whole_received_invoice_with_its_lines(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(new Transaction(
            new Id(7),
            new Id(2),
            TransactionDirection::Expense,
            new Money(5000),
            "Malt",
            new \DateTime('2026-12-02'),
            new Id(9),
            new TransactionInvoice(new InvoiceNumber('F-233'), 'Sullerica', null, new Money(1050), new Money(6050)),
            ExpenseCategory::Production,
        ));
        $supplierTaxIdentity = new TaxIdentity(new Id(4), "Sullerica SL", "B07654654", new Address("Camp Llarg 20", "07130"));
        $this->invoiceRepository->findById(new Id(2), new Id(9))->willReturn(new FullInvoice(
            new Id(9),
            new InvoiceNumber('F-233'),
            $supplierTaxIdentity,
            new TaxIdentity(new Id(1), "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new \DateTime('2026-12-02'),
            [new InvoiceLine('Pale malt', 2, new Money(2500), new Percentage(21))],
        ));
        $this->businessRepository->findByTaxIdentityId(new Id(2), new Id(4))
            ->willReturn(new Business(new Id(31), new Id(2), "Sullerica", $supplierTaxIdentity));

        $expense = $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));

        $this->assertSame('Malt', $expense['description']);
        $this->assertSame('F-233', $expense['invoice']['invoice_number']);
        $this->assertSame(31, $expense['invoice']['counterparty_id']);
        $this->assertSame('Sullerica SL', $expense['invoice']['emitter_tax_name']);
        $this->assertSame(1050, $expense['invoice']['vat_amount_cents']);
        $this->assertSame(6050, $expense['invoice']['total_amount_cents']);
        $this->assertSame(['Pale malt'], array_column($expense['invoice']['lines'], 'concept'));
    }

    public function test_fails_when_the_account_has_no_such_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))->willReturn(null);

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));
    }

    public function test_an_income_is_not_an_expense(): void
    {
        $this->transactionRepository->findById(new Id(2), new Id(7))
            ->willReturn($this->transaction(TransactionDirection::Income));

        $this->expectException(ExpenseNotFoundException::class);

        $this->buildUseCase()(new GetExpenseCommand(new Id(2), new Id(7)));
    }

    private function transaction(TransactionDirection $direction): Transaction
    {
        return new Transaction(
            new Id(7),
            new Id(2),
            $direction,
            new Money(1250),
            "Rent",
            new \DateTime('2026-12-01'),
            category: TransactionDirection::Expense === $direction ? ExpenseCategory::Fixed : null,
        );
    }

    private function buildUseCase(): GetExpenseUseCase
    {
        return new GetExpenseUseCase(
            $this->transactionRepository->reveal(),
            $this->invoiceRepository->reveal(),
            $this->attachmentRepository->reveal(),
            $this->businessRepository->reveal(),
        );
    }
}
