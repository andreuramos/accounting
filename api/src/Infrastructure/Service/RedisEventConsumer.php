<?php

namespace App\Infrastructure\Service;

use App\Application\Service\EventDispatcher;
use App\Domain\Events\Event;
use App\Domain\Events\InvoiceEmittedEvent;
use Predis\ClientInterface;

class RedisEventConsumer
{
    public const FAILED_QUEUE = 'events:failed';
    private const POP_TIMEOUT_SECONDS = 5;

    /** @var array<string, class-string<Event>> */
    private const EVENT_CLASSES = [
        InvoiceEmittedEvent::NAME => InvoiceEmittedEvent::class,
    ];

    public function __construct(
        private readonly ClientInterface $redis,
        private readonly EventDispatcher $eventDispatcher,
    ) {
    }

    public function __invoke(): void
    {
        echo "listening events...\n";

        while (true) {
            $this->consumeOne();
        }
    }

    /**
     * Waits for one queued event and dispatches it. A failing event is moved to
     * the failed queue so that it does not stop the worker and can be retried.
     */
    public function consumeOne(): void
    {
        $item = $this->redis->brpop([RedisEventPublisher::EVENTS_QUEUE], self::POP_TIMEOUT_SECONDS);
        if (null === $item) {
            return;
        }
        [, $payload] = $item;

        try {
            $event = $this->deserialize($payload);
            echo "dispatching {$event->name()}: $payload\n";
            $this->eventDispatcher->dispatch($event);
        } catch (\Throwable $throwable) {
            fwrite(STDERR, "failed processing event $payload: $throwable\n");
            $this->redis->lpush(self::FAILED_QUEUE, [$payload]);
        }
    }

    private function deserialize(string $payload): Event
    {
        $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        $eventClass = self::EVENT_CLASSES[$data['name'] ?? ''] ?? null;
        if (null === $eventClass) {
            throw new \UnexpectedValueException("Unknown event: " . ($data['name'] ?? '(no name)'));
        }

        return $eventClass::fromArray($data);
    }
}
