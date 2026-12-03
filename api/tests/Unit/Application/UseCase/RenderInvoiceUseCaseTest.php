<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\RenderInvoice\RenderInvoiceCommand;
use App\Application\UseCase\RenderInvoice\RenderInvoiceUseCase;
use App\Domain\Entities\Account;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\Service\FileSaverInterface;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Logo;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Test\Fixtures\Image;

class RenderInvoiceUseCaseTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceAggregateRepository;
    private $invoiceRenderer;
    private $fileSaver;
    private $accountRepository;
    private $fileReader;

    public function setUp(): void
    {
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->invoiceRenderer = $this->prophesize(InvoiceRendererInterface::class);
        $this->fileSaver = $this->prophesize(FileSaverInterface::class);
        $this->accountRepository = $this->prophesize(AccountRepositoryInterface::class);
        $this->accountRepository->getByIdOrFail(Argument::any())->willReturn(new Account(new Id(1), new Id(1)));
        $this->fileReader = $this->prophesize(FileReaderInterface::class);
        $this->fileReader->__invoke(Argument::any())->willReturn(null);
    }

    public function test_throws_exception_when_invoice_not_found(): void
    {
        $command = new RenderInvoiceCommand(1,"2023001");
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willThrow(InvoiceNotFoundException::class);
        $useCase = $this->buildUseCase();

        $this->expectException(InvoiceNotFoundException::class);

        $useCase($command);
    }
    
    public function test_uses_renderer_to_generate_the_file(): void
    {
        $command = new RenderInvoiceCommand(1,"2023001");
        $invoiceAggregate = $this->createMock(InvoiceAggregate::class);
        $this->invoiceAggregateRepository
            ->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $this->fileSaver->__invoke(Argument::cetera())
            ->willReturn("file/url.pdf");
        
        $this->invoiceRenderer->__invoke($invoiceAggregate, null, null)
            ->shouldBeCalled()
            ->willReturn("filecontents");
        
        $useCase = $this->buildUseCase();
        $useCase($command);
    }
    
    public function test_renders_with_the_iban_of_the_account(): void
    {
        $command = new RenderInvoiceCommand(1, "2026001");
        $invoiceAggregate = $this->createMock(InvoiceAggregate::class);
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $iban = new Iban('ES9121000418450200051332');
        $this->accountRepository->getByIdOrFail(Argument::that(fn (Id $id) => $id->getInt() === 1))
            ->willReturn(new Account(new Id(1), new Id(1), $iban));
        $this->fileSaver->__invoke(Argument::cetera())->willReturn("file/url.pdf");

        $this->invoiceRenderer->__invoke($invoiceAggregate, $iban, null)
            ->shouldBeCalled()
            ->willReturn("filecontents");

        $this->buildUseCase()($command);
    }

    public function test_renders_with_the_logo_of_the_account(): void
    {
        $command = new RenderInvoiceCommand(1, "2026001");
        $invoiceAggregate = $this->createMock(InvoiceAggregate::class);
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $png = Image::png();
        $this->fileReader->__invoke('1-logo')->willReturn($png);
        $this->fileSaver->__invoke(Argument::cetera())->willReturn("file/url.pdf");

        $this->invoiceRenderer->__invoke(
            $invoiceAggregate,
            null,
            Argument::that(fn (Logo $logo) => $logo->content === $png),
        )->shouldBeCalled()->willReturn("filecontents");

        $this->buildUseCase()($command);
    }

    public function test_saves_invoice_file(): void
    {
        $command = new RenderInvoiceCommand(1,"2025001");
        $invoiceAggregate = $this->createMock(InvoiceAggregate::class);
        $fileContents = "filecontent";
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $this->invoiceRenderer->__invoke(Argument::cetera())
            ->willReturn($fileContents);

        $this->fileSaver->__invoke($fileContents, "1-2025001.pdf")
            ->shouldBeCalled()
            ->willReturn("url/to/1-2025001.pdf");
        
        $useCase = $this->buildUseCase();
        $useCase($command);
    }
    
    public function test_saves_file_route_to_aggregate(): void
    {
        $this->markTestIncomplete('not implemented');
    }

    private function buildUseCase()
    {
        return new RenderInvoiceUseCase(
            $this->invoiceAggregateRepository->reveal(),
            $this->invoiceRenderer->reveal(),
            $this->fileSaver->reveal(),
            $this->accountRepository->reveal(),
            $this->fileReader->reveal(),
        );
    }
}
