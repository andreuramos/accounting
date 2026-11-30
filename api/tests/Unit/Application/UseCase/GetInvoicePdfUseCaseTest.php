<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\GetInvoicePdf\GetInvoicePdfCommand;
use App\Application\UseCase\GetInvoicePdf\GetInvoicePdfUseCase;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Exception\InvoicePdfNotReadyException;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class GetInvoicePdfUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceRepository;
    private $fileReader;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->fileReader = $this->prophesize(FileReaderInterface::class);
    }

    public function test_fails_when_invoice_is_not_from_the_account(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willThrow(new InvoiceNotFoundException('2026-00001'));
        $this->fileReader->__invoke(Argument::any())->shouldNotBeCalled();

        $this->expectException(InvoiceNotFoundException::class);

        $this->buildUseCase()(new GetInvoicePdfCommand(new Id(22), '2026-00001'));
    }

    public function test_fails_when_pdf_is_not_rendered_yet(): void
    {
        $this->givenInvoiceExists();
        $this->fileReader->__invoke('22-2026-00001.pdf')->willReturn(null);

        $this->expectException(InvoicePdfNotReadyException::class);

        $this->buildUseCase()(new GetInvoicePdfCommand(new Id(22), '2026-00001'));
    }

    public function test_returns_rendered_pdf(): void
    {
        $this->givenInvoiceExists();
        $this->fileReader->__invoke('22-2026-00001.pdf')->willReturn('%PDF-1.7 ...');

        $pdf = $this->buildUseCase()(new GetInvoicePdfCommand(new Id(22), '2026-00001'));

        $this->assertSame('%PDF-1.7 ...', $pdf);
    }

    private function givenInvoiceExists(): void
    {
        $this->invoiceRepository->findByAccountIdAndNumber(
            Argument::that(fn (Id $id) => $id->getInt() === 22),
            Argument::that(fn (InvoiceNumber $number) => $number->number === '2026-00001'),
        )->willReturn($this->prophesize(InvoiceAggregate::class)->reveal());
    }

    private function buildUseCase(): GetInvoicePdfUseCase
    {
        return new GetInvoicePdfUseCase(
            $this->invoiceRepository->reveal(),
            $this->fileReader->reveal(),
        );
    }
}
