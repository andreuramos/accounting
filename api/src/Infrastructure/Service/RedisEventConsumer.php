<?php

namespace App\Infrastructure\Service;

use App\Application\Service\EventDispatcher;
use App\Domain\Events\Event;
use App\Domain\Events\InvoiceEmittedEvent;

class RedisEventConsumer
{
    public const MAX_ATTEMPTS = 3;
    private const RESERVE_TIMEOUT_SECONDS = 5;

    /** @var array<string, class-string<Event>> */
    private const EVENT_CLASSES = [
        InvoiceEmittedEvent::NAME => InvoiceEmittedEvent::class,
    ];

    /**
     * @param int $maxLifetimeSeconds the worker exits after this long, so that it is
     *            restarted with fresh connections before MySQL drops an idle one
     * @param ?\Closure(string $line, bool $isError): void $log defaults to stdout/stderr
     */
    public function __construct(
        private readonly RedisEventQueue $queue,
        private readonly EventDispatcher $eventDispatcher,
        private readonly \PDO $pdo,
        private readonly int $maxLifetimeSeconds = 3600,
        private readonly ?\Closure $log = null,
    ) {
    }

    public function __invoke(): void
    {
        $requeued = $this->queue->requeueUnfinished();
        $this->log("listening events... ($requeued unfinished requeued)");

        $stopAt = time() + $this->maxLifetimeSeconds;
        while (time() < $stopAt) {
            $this->consumeOne();
        }

        $this->log("max lifetime reached, exiting to restart with fresh connections");
    }

    /**
     * Waits for one queued event and dispatches it. Returns whether one was handled.
     *
     * @throws DatabaseUnreachableException when the database cannot be reached: the
     *         message stays in processing and is requeued when the worker restarts
     */
    public function consumeOne(): bool
    {
        $message = $this->queue->reserve(self::RESERVE_TIMEOUT_SECONDS);
        if (null === $message) {
            return false;
        }

        $this->assertDatabaseIsReachable();

        try {
            $event = $this->deserialize($message);
            $this->log("dispatching {$event->name()}: $message");
            $this->eventDispatcher->dispatch($event);
            $this->queue->acknowledge($message);
        } catch (\Throwable $throwable) {
            $willRetry = $this->queue->release($message, $throwable->getMessage(), self::MAX_ATTEMPTS);
            $this->log(sprintf(
                "failed processing %s (%s): %s",
                $message,
                $willRetry ? 'will retry' : 'moved to ' . RedisEventQueue::FAILED,
                $throwable,
            ), true);
        }

        return true;
    }

    private function log(string $line, bool $isError = false): void
    {
        if (null !== $this->log) {
            ($this->log)($line, $isError);
            return;
        }

        fwrite($isError ? STDERR : STDOUT, $line . "\n");
    }

    private function assertDatabaseIsReachable(): void
    {
        try {
            // @ hides the "MySQL server has gone away" warning, the exception says it
            @$this->pdo->query('SELECT 1');
        } catch (\PDOException $exception) {
            throw new DatabaseUnreachableException($exception);
        }
    }

    private function deserialize(string $message): Event
    {
        $data = json_decode($message, true, 512, JSON_THROW_ON_ERROR)['event'] ?? null;
        $eventClass = self::EVENT_CLASSES[$data['name'] ?? ''] ?? null;
        if (null === $eventClass) {
            throw new \UnexpectedValueException("Unknown event: " . ($data['name'] ?? '(no name)'));
        }

        return $eventClass::fromArray($data);
    }
}
