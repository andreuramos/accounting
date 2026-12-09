<?php

namespace Test\Unit\Domain\Service;

use App\Application\Service\Timestamper;
use App\Application\UseCase\EmitInvoice\InvoiceNumberGenerator;
use App\Domain\Entities\Invoice;
use App\Domain\Repository\InvoiceAggregateRepositoryInterface;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use DateTime;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class InvoiceNumberGeneratorTest extends TestCase
{
    use ProphecyTrait;

    private $invoiceAggregateRepository;
    private $timestamper;
    private Id $accountId;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceAggregateRepository = $this->prophesize(InvoiceAggregateRepositoryInterface::class);
        $this->timestamper = $this->prophesize(Timestamper::class);
        $this->accountId = new Id(2);
    }

    public function test_starts_with_year_prefix()
    {
        $this->invoiceAggregateRepository->findLastEmittedByAccount($this->accountId)
            ->willReturn(null);
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-23'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $this->assertStringStartsWith('2023', $result->number);
    }

    public function test_suffix_is_5_characters_long()
    {
        $this->invoiceAggregateRepository->findLastEmittedByAccount($this->accountId)
            ->willReturn(null);
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-23'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $number = $result->number;
        $suffix = substr($number, 5);
        $this->assertEquals(5, strlen($suffix));
    }

    public function test_generates_correlative_to_the_last_one()
    {
        $lastInvoice = new Invoice(
            new Id(1),
            new InvoiceNumber('2023-00001'),
            new Id(1),
            new Id(23),
            new \DateTime('2023-05-24'),
        );
        $this->invoiceAggregateRepository->findLastEmittedByAccount($this->accountId)
            ->willReturn($lastInvoice);
        $this->timestamper->__invoke()->willReturn(date_create('2023-05-24'));
        $service = $this->buildService();

        $result = $service($this->accountId);

        $correlativeValue = (int) substr($result->number, 5);
        $this->assertEquals(2, $correlativeValue);
    }
    
    public function test_starts_over_numeration_if_last_invoice_is_in_previous_year(): void
    {
        $this->lastInvoiceIs('2023-00005', '2023-12-20');
        $this->timestamper->__invoke()->willReturn(date_create('2024-01-10'));

        $result = $this->buildService()($this->accountId);

        $this->assertEquals('2024-00001', $result->number);
    }

    public function test_continues_the_numeration_of_the_year_when_the_last_invoice_is_dated_in_the_previous_one(): void
    {
        $this->lastInvoiceIs('2027-00001', '2026-12-31');
        $this->timestamper->__invoke()->willReturn(date_create('2027-01-02'));

        $result = $this->buildService()($this->accountId);

        $this->assertEquals('2027-00002', $result->number);
    }

    private function lastInvoiceIs(string $number, string $date): void
    {
        $this->invoiceAggregateRepository->findLastEmittedByAccount($this->accountId)
            ->willReturn(new Invoice(
                new Id(1),
                new InvoiceNumber($number),
                new Id(1),
                new Id(23),
                new \DateTime($date),
            ));
    }

    private function buildService(): InvoiceNumberGenerator
    {
        return new InvoiceNumberGenerator(
            $this->invoiceAggregateRepository->reveal(),
            $this->timestamper->reveal(),
        );
    }
}
