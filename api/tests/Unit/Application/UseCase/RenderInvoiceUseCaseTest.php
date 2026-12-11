<?php

namespace Test\Unit\Application\UseCase;

use App\Application\UseCase\RenderInvoice\RenderInvoiceCommand;
use App\Application\UseCase\RenderInvoice\RenderInvoiceUseCase;
use App\Domain\Entities\Account;
use App\Domain\Entities\Business;
use App\Domain\Entities\Invoice;
use App\Domain\Entities\InvoiceAggregate;
use App\Domain\Entities\TaxIdentity;
use App\Domain\Exception\InvoiceNotFoundException;
use App\Domain\Repository\AccountRepositoryInterface;
use App\Domain\Repository\BusinessRepositoryInterface;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\Service\FileReaderInterface;
use App\Domain\Service\FileSaverInterface;
use App\Domain\Service\InvoiceRendererInterface;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Iban;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceLine;
use App\Domain\ValueObject\InvoiceNumber;
use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\Logo;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;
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
    private $businessRepository;

    public function setUp(): void
    {
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->invoiceRenderer = $this->prophesize(InvoiceRendererInterface::class);
        $this->fileSaver = $this->prophesize(FileSaverInterface::class);
        $this->accountRepository = $this->prophesize(AccountRepositoryInterface::class);
        $this->accountRepository->getByIdOrFail(Argument::any())->willReturn(new Account(new Id(1), new Id(1)));
        $this->fileReader = $this->prophesize(FileReaderInterface::class);
        $this->fileReader->__invoke(Argument::any())->willReturn(null);
        $this->businessRepository = $this->prophesize(BusinessRepositoryInterface::class);
        $this->businessRepository->findByTaxIdentityId(Argument::cetera())->willReturn(null);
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
        $invoiceAggregate = $this->invoice();
        $this->invoiceAggregateRepository
            ->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $this->fileSaver->__invoke(Argument::cetera())
            ->willReturn("file/url.pdf");
        
        $this->invoiceRenderer->__invoke($invoiceAggregate, Language::Spanish, null, null)
            ->shouldBeCalled()
            ->willReturn("filecontents");
        
        $useCase = $this->buildUseCase();
        $useCase($command);
    }
    
    public function test_renders_with_the_iban_of_the_account(): void
    {
        $command = new RenderInvoiceCommand(1, "2026001");
        $invoiceAggregate = $this->invoice();
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $iban = new Iban('ES9121000418450200051332');
        $this->accountRepository->getByIdOrFail(Argument::that(fn (Id $id) => $id->getInt() === 1))
            ->willReturn(new Account(new Id(1), new Id(1), $iban));
        $this->fileSaver->__invoke(Argument::cetera())->willReturn("file/url.pdf");

        $this->invoiceRenderer->__invoke($invoiceAggregate, Language::Spanish, $iban, null)
            ->shouldBeCalled()
            ->willReturn("filecontents");

        $this->buildUseCase()($command);
    }

    public function test_renders_with_the_logo_of_the_account(): void
    {
        $command = new RenderInvoiceCommand(1, "2026001");
        $invoiceAggregate = $this->invoice();
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())
            ->willReturn($invoiceAggregate);
        $png = Image::png();
        $this->fileReader->__invoke('1-logo')->willReturn($png);
        $this->fileSaver->__invoke(Argument::cetera())->willReturn("file/url.pdf");

        $this->invoiceRenderer->__invoke(
            $invoiceAggregate,
            Language::Spanish,
            null,
            Argument::that(fn (Logo $logo) => $logo->content === $png),
        )->shouldBeCalled()->willReturn("filecontents");

        $this->buildUseCase()($command);
    }

    /** @dataProvider languages */
    public function test_renders_in_the_language_of_the_customer_or_else_the_default_one(
        ?Language $customerLanguage,
        Language $expected,
    ): void {
        $invoice = $this->invoice();
        $this->invoiceAggregateRepository->findByAccountIdAndNumber(Argument::cetera())->willReturn($invoice);
        $this->accountRepository->getByIdOrFail(Argument::any())
            ->willReturn(new Account(new Id(1), new Id(1), defaultLanguage: Language::Catalan));
        $this->businessRepository->findByTaxIdentityId(new Id(1), new Id(7))->willReturn(
            new Business(new Id(5), new Id(1), "Atomic Garden", $invoice->receiverTaxIdentity(), $customerLanguage)
        );
        $this->fileSaver->__invoke(Argument::cetera())->willReturn("file/url.pdf");

        $this->invoiceRenderer->__invoke($invoice, $expected, null, null)
            ->shouldBeCalledOnce()
            ->willReturn("filecontents");

        $this->buildUseCase()(new RenderInvoiceCommand(1, "2026001"));
    }

    public function languages(): array
    {
        return [
            'customer with a language' => [Language::English, Language::English],
            'customer without one' => [null, Language::Catalan],
        ];
    }

    public function test_saves_invoice_file(): void
    {
        $command = new RenderInvoiceCommand(1,"2025001");
        $invoiceAggregate = $this->invoice();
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

    private function invoice(): InvoiceAggregate
    {
        return new InvoiceAggregate(
            new Invoice(new Id(9), new InvoiceNumber('2026001'), new Id(6), new Id(7), new \DateTime('2026-11-28')),
            [new InvoiceLine('Capsa', 3, new Money(1250), new Percentage(21))],
            new TaxIdentity(new Id(6), "Moixa Brewing SL", "B12345678", new Address("C Major 1", "07001")),
            new TaxIdentity(new Id(7), "Jaume Pons", "43186666T", new Address("C Major 23", "07001")),
        );
    }

    private function buildUseCase()
    {
        return new RenderInvoiceUseCase(
            $this->invoiceAggregateRepository->reveal(),
            $this->invoiceRenderer->reveal(),
            $this->fileSaver->reveal(),
            $this->accountRepository->reveal(),
            $this->fileReader->reveal(),
            $this->businessRepository->reveal(),
        );
    }
}
