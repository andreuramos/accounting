<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\UpdateInvoice\UpdateInvoiceCommand;
use App\Application\UseCase\UpdateInvoice\UpdateInvoiceUseCase;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class UpdateInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceRepository;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
    }

    public function test_marks_the_invoice_paid_and_returns_it(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(
            Argument::that(fn (Id $id) => $id->getInt() === 22),
            Argument::that(fn (InvoiceNumber $number) => $number->number === '2026-00001'),
        )->willReturn($this->invoice());
        $this->invoiceRepository->save(Argument::that(
            fn (InvoiceAggregate $invoice) => $invoice->id()->getInt() === 9
                && $invoice->paidOn() == new \DateTime('2026-12-01')
        ))->shouldBeCalledOnce()->willReturn(new Id(9));

        $invoice = $this->buildUseCase()(
            new UpdateInvoiceCommand(new Id(22), '2026-00001', new \DateTime('2026-12-01'))
        );

        $this->assertSame('2026-00001', $invoice['invoice_number']);
        $this->assertSame('2026-12-01', $invoice['paid_on']);
        $this->assertCount(1, $invoice['lines']);
    }

    public function test_marks_the_invoice_unpaid(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($this->invoice(new \DateTime('2026-12-01')));
        $this->invoiceRepository->save(Argument::that(fn (InvoiceAggregate $invoice) => null === $invoice->paidOn()))
            ->shouldBeCalledOnce()
            ->willReturn(new Id(9));

        $invoice = $this->buildUseCase()(new UpdateInvoiceCommand(new Id(22), '2026-00001', null));

        $this->assertNull($invoice['paid_on']);
    }

    public function test_fails_when_the_invoice_is_not_from_the_account(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willThrow(new InvoiceNotFoundException('2026-00001'));
        $this->invoiceRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceNotFoundException::class);

        $this->buildUseCase()(new UpdateInvoiceCommand(new Id(22), '2026-00001', new \DateTime('2026-12-01')));
    }

    public function test_fails_when_paid_before_the_invoice_date(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(Argument::cetera())->willReturn($this->invoice());
        $this->invoiceRepository->save(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvalidArgumentException::class);

        $this->buildUseCase()(new UpdateInvoiceCommand(new Id(22), '2026-00001', new \DateTime('2026-11-27')));
    }

    private function invoice(?\DateTime $paidOn = null): InvoiceAggregate
    {
        return new InvoiceAggregate(
            new Invoice(
                new Id(9),
                new InvoiceNumber('2026-00001'),
                new Id(1),
                new Id(2),
                new \DateTime('2026-11-28'),
                $paidOn,
            ),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
            new TaxIdentity(new Id(1), "Moixa", "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new TaxIdentity(new Id(2), "Atomic Garden", "Jaume Pons", "43186666T", new Address("C Major 23", "07001")),
        );
    }

    private function buildUseCase(): UpdateInvoiceUseCase
    {
        return new UpdateInvoiceUseCase($this->invoiceRepository->reveal());
    }
}
