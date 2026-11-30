<?php

namespace App\Application\Service;

use App\Application\Listeners\EventListenerInterface;
use App\Domain\Events\Event;

class EventDispatcher
{
    /**
     * @param array<class-string<Event>, EventListenerInterface[]> $listeners
     */
    public function __construct(
        private readonly array $listeners = [],
    ) {
    }

    public function dispatch(Event $event): void
    {
        foreach ($this->listeners[get_class($event)] ?? [] as $listener) {
            $listener($event);
        }
    }
}
