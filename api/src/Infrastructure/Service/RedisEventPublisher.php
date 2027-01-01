<?php

namespace App\Infrastructure\Service;

use App\Application\Service\EventPublisherInterface;
use App\Domain\Events\Event;
use Predis\PredisException;

class RedisEventPublisher implements EventPublisherInterface
{
    private readonly \Closure $log;

    public function __construct(
        private readonly RedisEventQueue $queue,
        ?\Closure $log = null,
    ) {
        $this->log = $log ?? error_log(...);
    }

    public function publish(Event $event): void
    {
        try {
            $this->queue->push($event);
        } catch (PredisException $exception) {
            ($this->log)(sprintf('Event not published: %s (%s)', json_encode($event), $exception->getMessage()));
        }
    }
}
