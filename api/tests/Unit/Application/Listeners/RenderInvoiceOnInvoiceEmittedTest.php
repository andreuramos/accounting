<?php

namespace Test\Unit\Application\Listeners;

use App\Application\Listeners\RenderInvoiceOnInvoiceEmitted;
use App\Application\UseCase\RenderInvoice\RenderInvoiceCommand;
use App\Application\UseCase\RenderInvoice\RenderInvoiceUseCase;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class RenderInvoiceOnInvoiceEmittedTest extends TestCase
{
    use ProphecyTrait;

    public function test_renders_the_emitted_invoice(): void
    {
        $useCase = $this->prophesize(RenderInvoiceUseCase::class);
        $useCase->__invoke(Argument::that(
            fn (RenderInvoiceCommand $command) =>
                $command->accountId === 22 && $command->invoiceNumber === '20230001'
        ))->shouldBeCalledOnce();

        $listener = new RenderInvoiceOnInvoiceEmitted($useCase->reveal());

        $listener(new InvoiceEmittedEvent(
            new Id(22),
            new \DateTime(),
            new InvoiceNumber('20230001'),
        ));
    }
}
