<?php

namespace App\Infrastructure\Service;

use App\Application\Service\EventPublisherInterface;
use App\Domain\Events\Event;
use Predis\ClientInterface;

class RedisEventPublisher implements EventPublisherInterface
{
    public const EVENTS_QUEUE = 'events';

    public function __construct(
        private readonly ClientInterface $redis,
    ) {
    }

    public function publish(Event $event): void
    {
        $this->redis->lpush(self::EVENTS_QUEUE, [json_encode($event->jsonSerialize())]);
    }
}
