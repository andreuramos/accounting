<?php

namespace Test\Unit\Domain\Service;

use App\Application\Service\Timestamper;
use App\Application\UseCase\EmitInvoice\InvoiceNumberGenerator;
use App\Domain\Repository\InvoiceRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use DateTime;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class InvoiceNumberGeneratorTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceRepository;
    private $timestamper;
    private Id $accountId;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceRepository = $this->prophesize(InvoiceRepositoryInterface::class);
        $this->timestamper = $this->prophesize(Timestamper::class);
        $this->accountId = new Id(2);
    }

    public function test_starts_with_year_prefix()
    {
        $this->invoiceRepository->findLastEmittedNumber($this->accountId)->willReturn(null);
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-23'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $this->assertStringStartsWith('2023', $result->number);
    }

    public function test_suffix_is_5_characters_long()
    {
        $this->invoiceRepository->findLastEmittedNumber($this->accountId)->willReturn(null);
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-23'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $number = $result->number;
        $suffix = substr($number, 5);
        $this->assertEquals(5, strlen($suffix));
    }

    public function test_generates_correlative_to_the_last_one()
    {
        $this->invoiceRepository->findLastEmittedNumber($this->accountId)
            ->willReturn(new InvoiceNumber('2023-00001'));
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-24'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $correlativeValue = (int) substr($result->number, 5);
        $this->assertEquals(2, $correlativeValue);
    }
    
    public function test_starts_over_numeration_if_last_invoice_is_in_previous_year(): void
    {
        $this->lastInvoiceIs('2023-00005');
        $this->timestamper->__invoke()->willReturn(date_create('2024-01-10'));

        $result = $this->buildService()($this->accountId);

        $this->assertEquals('2024-00001', $result->number);
    }

    public function test_continues_the_numeration_of_the_year_of_the_last_number(): void
    {
        $this->lastInvoiceIs('2027-00001');
        $this->timestamper->__invoke()->willReturn(date_create('2027-01-02'));

        $result = $this->buildService()($this->accountId);

        $this->assertEquals('2027-00002', $result->number);
    }

    private function lastInvoiceIs(string $number): void
    {
        $this->invoiceRepository->findLastEmittedNumber($this->accountId)->willReturn(new InvoiceNumber($number));
    }

    private function buildService(): InvoiceNumberGenerator
    {
        return new InvoiceNumberGenerator(
            $this->invoiceRepository->reveal(),
            $this->timestamper->reveal(),
        );
    }
}
