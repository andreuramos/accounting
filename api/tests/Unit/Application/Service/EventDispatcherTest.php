<?php

namespace Test\Unit\Application\Service;

use App\Application\Listeners\EventListenerInterface;
use App\Application\Service\EventDispatcher;
use App\Domain\Events\Event;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

class EventDispatcherTest extends TestCase
{
    use ProphecyTrait;

    public function test_calls_every_listener_registered_for_the_event(): void
    {
        $event = $this->buildEvent();
        $first = $this->prophesize(EventListenerInterface::class);
        $second = $this->prophesize(EventListenerInterface::class);
        $first->__invoke($event)->shouldBeCalledOnce();
        $second->__invoke($event)->shouldBeCalledOnce();

        $dispatcher = new EventDispatcher([
            InvoiceEmittedEvent::class => [$first->reveal(), $second->reveal()],
        ]);

        $dispatcher->dispatch($event);
    }

    public function test_ignores_events_without_listeners(): void
    {
        $listener = $this->prophesize(EventListenerInterface::class);
        $listener->__invoke(\Prophecy\Argument::any())->shouldNotBeCalled();

        $dispatcher = new EventDispatcher([
            'Some\\OtherEvent' => [$listener->reveal()],
        ]);

        $dispatcher->dispatch($this->buildEvent());
    }

    private function buildEvent(): Event
    {
        return new InvoiceEmittedEvent(new Id(1), new \DateTime(), new InvoiceNumber('1'));
    }
}
