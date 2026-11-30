<?php

namespace App\Infrastructure\Service;

use App\Application\Service\EventPublisherInterface;
use App\Domain\Events\Event;

class RedisEventPublisher implements EventPublisherInterface
{
    public function __construct(
        private readonly RedisEventQueue $queue,
    ) {
    }

    public function publish(Event $event): void
    {
        $this->queue->push($event);
    }
}
