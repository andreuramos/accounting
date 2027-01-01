<?php

namespace Test\Unit\Application\UseCase;

use App\Application\Service\TaxIdentityResolver;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceCommand;
use App\Application\UseCase\RecordSimplifiedInvoice\RecordSimplifiedInvoiceUseCase;
use App\Domain\Entities\SimplifiedInvoice;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Entities\Transaction;
use App\Domain\Exception\TaxIdentityNotFoundException;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\Repository\TransactionRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use App\Domain\ValueObject\TransactionDirection;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\FakeUnitOfWork;

class RecordSimplifiedInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $taxIdentityResolver;
    private $invoiceRepository;
    private $transactionRepository;
    private FakeUnitOfWork $unitOfWork;

    public function setUp(): void
    {
        $this->unitOfWork = new FakeUnitOfWork();
        $this->taxIdentityResolver = $this->prophesize(TaxIdentityResolver::class);
        $this->taxIdentityResolver->forAccount(new Id(2))->willReturn(
            new TaxIdentity(new Id(7), 'Cervesera SL', 'B07654321', new Address('Camp Llarg 20', '07130')),
        );
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->invoiceRepository->save(Argument::any())->willReturn(new Id(40));
        $this->transactionRepository = $this->prophesize(TransactionRepositoryInterface::class);
        $this->transactionRepository->save(Argument::any())->willReturn(new Id(58));
    }

    public function test_saves_a_simplified_invoice_emitted_by_the_account_with_a_line_per_vat_rate(): void
    {
        $this->invoiceRepository->save(Argument::that(
            fn (SimplifiedInvoice $invoice) =>
                'B07654321' === $invoice->emitter->taxNumber
                && $invoice->date == new \DateTime('2026-12-20')
                && $invoice->paidOn() == new \DateTime('2026-12-20')
                && $invoice->lines == [
                    new InvoiceLine('Drinks', 1, new Money(413_22), new Percentage(21)),
                    new InvoiceLine('Christmas market', 1, new Money(181_82), new Percentage(10)),
                ]
        ))->shouldBeCalled()->willReturn(new Id(40));

        ($this->useCase())($this->command());
    }

    public function test_books_the_base_amount_as_an_income_of_the_invoice(): void
    {
        $this->transactionRepository->save(Argument::that(
            fn (Transaction $income) =>
                TransactionDirection::Income === $income->direction
                && new Id(2) == $income->accountId
                && 595_04 === $income->amount->amountCents
                && 'Christmas market' === $income->description
                && $income->date == new \DateTime('2026-12-20')
                && new Id(40) == $income->invoiceId
        ))->shouldBeCalled()->willReturn(new Id(58));

        $incomeId = ($this->useCase())($this->command());

        $this->assertEquals(new Id(58), $incomeId);
    }

    public function test_an_account_without_its_tax_data_cannot_record_one(): void
    {
        $this->taxIdentityResolver->forAccount(new Id(2))->willThrow(new TaxIdentityNotFoundException());
        $this->invoiceRepository->save(Argument::any())->shouldNotBeCalled();
        $this->transactionRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(TaxIdentityNotFoundException::class);

        ($this->useCase())($this->command());
    }

    private function command(): RecordSimplifiedInvoiceCommand
    {
        return new RecordSimplifiedInvoiceCommand(
            new Id(2),
            new \DateTime('2026-12-20'),
            'Christmas market',
            [
                ['amount' => 413_22, 'vat_percent' => 21, 'concept' => 'Drinks'],
                ['amount' => 181_82, 'vat_percent' => 10],
            ],
        );
    }

    private function useCase(): RecordSimplifiedInvoiceUseCase
    {
        return new RecordSimplifiedInvoiceUseCase(
            $this->taxIdentityResolver->reveal(),
            $this->invoiceRepository->reveal(),
            $this->transactionRepository->reveal(),
            $this->unitOfWork,
        );
    }
}
