<?php

namespace App\Infrastructure\Service;

use App\Domain\Events\Event;
use Predis\ClientInterface;

/**
 * Reliable event queue on Redis lists.
 *
 * Messages are JSON envelopes: {"attempts": int, "event": {...}, "last_error": ?string}.
 * A reserved message sits in the processing list until it is acknowledged or
 * released, so a worker that dies mid-job does not lose it.
 *
 * Assumes a single worker: requeueUnfinished() takes back everything in processing.
 */
class RedisEventQueue
{
    public const EVENTS = 'events';
    public const PROCESSING = 'events:processing';
    public const FAILED = 'events:failed';

    public function __construct(
        private readonly ClientInterface $redis,
    ) {
    }

    public function push(Event $event): void
    {
        $this->redis->lpush(self::EVENTS, [$this->encode([
            'attempts' => 0,
            'event' => $event->jsonSerialize(),
        ])]);
    }

    /**
     * Waits up to $timeoutSeconds for a message and moves it to the processing list.
     */
    public function reserve(int $timeoutSeconds): ?string
    {
        return $this->redis->blmove(self::EVENTS, self::PROCESSING, 'RIGHT', 'LEFT', $timeoutSeconds);
    }

    public function acknowledge(string $message): void
    {
        $this->redis->lrem(self::PROCESSING, 1, $message);
    }

    /**
     * Gives back a message that failed: queued again until it reaches $maxAttempts,
     * then moved to the failed list. Returns whether it will be retried.
     */
    public function release(string $message, string $error, int $maxAttempts): bool
    {
        $envelope = json_decode($message, true);
        $processable = is_array($envelope) && isset($envelope['event']);
        if (!$processable) {
            // not a message we can ever process: keep it as it came, for inspection
            $envelope = ['event' => null, 'raw' => $message];
        }

        $envelope['attempts'] = ($envelope['attempts'] ?? 0) + 1;
        $envelope['last_error'] = $error;
        $willRetry = $processable && $envelope['attempts'] < $maxAttempts;

        $this->redis->lpush($willRetry ? self::EVENTS : self::FAILED, [$this->encode($envelope)]);
        $this->acknowledge($message);

        return $willRetry;
    }

    /**
     * Puts messages left in processing by a worker that stopped back at the front
     * of the queue. Returns how many were moved.
     */
    public function requeueUnfinished(): int
    {
        $moved = 0;
        while (null !== $this->redis->lmove(self::PROCESSING, self::EVENTS, 'RIGHT', 'RIGHT')) {
            $moved++;
        }

        return $moved;
    }

    /**
     * Queues every failed message again with its attempts reset. Messages that
     * cannot be processed at all stay in the failed list. Returns how many were queued.
     */
    public function retryFailed(): int
    {
        $retried = 0;
        $total = $this->redis->llen(self::FAILED);
        for ($i = 0; $i < $total; $i++) {
            $message = $this->redis->rpop(self::FAILED);
            if (null === $message) {
                break;
            }
            $envelope = json_decode($message, true);
            if (!is_array($envelope) || empty($envelope['event'])) {
                $this->redis->lpush(self::FAILED, [$message]);
                continue;
            }
            $this->redis->lpush(self::EVENTS, [$this->encode([
                'attempts' => 0,
                'event' => $envelope['event'],
            ])]);
            $retried++;
        }

        return $retried;
    }

    public function size(string $list): int
    {
        return $this->redis->llen($list);
    }

    private function encode(array $envelope): string
    {
        return json_encode($envelope, JSON_THROW_ON_ERROR);
    }
}
