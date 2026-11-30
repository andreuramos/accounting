<?php

namespace App\Application\Listeners;

use App\Application\UseCase\RenderInvoice\RenderInvoiceCommand;
use App\Application\UseCase\RenderInvoice\RenderInvoiceUseCase;
use App\Domain\Events\Event;
use App\Domain\Events\InvoiceEmittedEvent;

class RenderInvoiceOnInvoiceEmitted implements EventListenerInterface
{
    public function __construct(
        private readonly RenderInvoiceUseCase $renderInvoiceUseCase,
    ) {
    }

    public function __invoke(Event $event): void
    {
        if (!$event instanceof InvoiceEmittedEvent) {
            throw new \InvalidArgumentException(
                "Expected " . InvoiceEmittedEvent::class . ", got " . get_class($event)
            );
        }

        ($this->renderInvoiceUseCase)(new RenderInvoiceCommand(
            $event->accountId()->getInt(),
            (string) $event->invoiceNumber(),
        ));
    }
}
