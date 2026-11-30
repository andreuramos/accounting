<?php

namespace Test\Integration\Worker;

use App\Application\Listeners\EventListenerInterface;
use App\Application\Service\EventDispatcher;
use App\Domain\Events\Event;
use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Infrastructure\ContainerFactory;
use App\Infrastructure\Service\DatabaseUnreachableException;
use App\Infrastructure\Service\RedisEventConsumer;
use App\Infrastructure\Service\RedisEventPublisher;
use App\Infrastructure\Service\RedisEventQueue;
use DI\Container;
use PHPUnit\Framework\TestCase;
use Predis\ClientInterface;

class RedisEventConsumerTest extends TestCase
{
    private Container $container;
    private ClientInterface $redis;
    private RedisEventQueue $queue;
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->container = ContainerFactory::create();
        $this->redis = $this->container->get(ClientInterface::class);
        // safety net: only ever wipe the test Redis database
        $this->assertSame(1, $this->redis->getConnection()->getParameters()->database);
        $this->redis->flushdb();
        $this->queue = $this->container->get(RedisEventQueue::class);
    }

    protected function tearDown(): void
    {
        $this->redis->flushdb();
        parent::tearDown();
    }

    public function test_published_event_reaches_its_listener(): void
    {
        $listener = $this->recordingListener();
        $this->publish($this->event('2023-00001'));

        $handled = $this->buildConsumer($listener)->consumeOne();

        $this->assertTrue($handled);
        $this->assertCount(1, $listener->events);
        $this->assertSame('2023-00001', (string) $listener->events[0]->invoiceNumber());
        $this->assertSame(22, $listener->events[0]->accountId()->getInt());
        $this->assertQueueSizes(events: 0, processing: 0, failed: 0);
    }

    public function test_events_are_consumed_in_publishing_order(): void
    {
        $listener = $this->recordingListener();
        $consumer = $this->buildConsumer($listener);
        $this->publish($this->event('first'));
        $this->publish($this->event('second'));

        $consumer->consumeOne();
        $consumer->consumeOne();

        $this->assertSame(
            ['first', 'second'],
            array_map(fn (InvoiceEmittedEvent $e) => (string) $e->invoiceNumber(), $listener->events),
        );
    }

    public function test_failing_event_is_retried_then_moved_to_failed(): void
    {
        $listener = $this->recordingListener(fail: true);
        $consumer = $this->buildConsumer($listener);
        $this->publish($this->event('2023-00001'));

        for ($i = 0; $i < RedisEventConsumer::MAX_ATTEMPTS; $i++) {
            $this->assertTrue($consumer->consumeOne());
        }

        $this->assertCount(RedisEventConsumer::MAX_ATTEMPTS, $listener->events);
        $this->assertQueueSizes(events: 0, processing: 0, failed: 1);
        $failed = json_decode($this->redis->lindex(RedisEventQueue::FAILED, 0), true);
        $this->assertSame(RedisEventConsumer::MAX_ATTEMPTS, $failed['attempts']);
        $this->assertSame('rendering failed', $failed['last_error']);
        $this->assertSame('2023-00001', $failed['event']['invoiceNumber']);
    }

    public function test_unreadable_message_goes_straight_to_failed(): void
    {
        $this->redis->lpush(RedisEventQueue::EVENTS, ['not json']);

        $this->buildConsumer($this->recordingListener())->consumeOne();

        $this->assertQueueSizes(events: 0, processing: 0, failed: 1);
        $failed = json_decode($this->redis->lindex(RedisEventQueue::FAILED, 0), true);
        $this->assertSame('not json', $failed['raw']);
    }

    public function test_retry_failed_queues_failed_events_again(): void
    {
        $consumer = $this->buildConsumer($this->recordingListener(fail: true));
        $this->publish($this->event('2023-00001'));
        for ($i = 0; $i < RedisEventConsumer::MAX_ATTEMPTS; $i++) {
            $consumer->consumeOne();
        }
        $this->redis->lpush(RedisEventQueue::FAILED, ['not json']);

        $retried = $this->queue->retryFailed();

        $this->assertSame(1, $retried);
        $this->assertQueueSizes(events: 1, processing: 0, failed: 1);
        $listener = $this->recordingListener();
        $this->buildConsumer($listener)->consumeOne();
        $this->assertCount(1, $listener->events);
    }

    public function test_message_left_in_processing_is_requeued_on_start(): void
    {
        $this->publish($this->event('2023-00001'));
        // a worker reserved it and died before finishing
        $this->queue->reserve(1);
        $this->assertQueueSizes(events: 0, processing: 1, failed: 0);

        $this->assertSame(1, $this->queue->requeueUnfinished());

        $listener = $this->recordingListener();
        $this->buildConsumer($listener)->consumeOne();
        $this->assertCount(1, $listener->events);
        $this->assertQueueSizes(events: 0, processing: 0, failed: 0);
    }

    public function test_unreachable_database_keeps_message_for_after_restart(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('query')->willThrowException(new \PDOException('MySQL server has gone away'));
        $listener = $this->recordingListener();
        $consumer = new RedisEventConsumer(
            $this->queue,
            new EventDispatcher([InvoiceEmittedEvent::class => [$listener]]),
            $pdo,
            log: $this->collectLogs(),
        );
        $this->publish($this->event('2023-00001'));

        try {
            $consumer->consumeOne();
            $this->fail('Expected ' . DatabaseUnreachableException::class);
        } catch (DatabaseUnreachableException) {
        }

        $this->assertCount(0, $listener->events);
        $this->assertQueueSizes(events: 0, processing: 1, failed: 0);
    }

    public function test_worker_exits_after_its_max_lifetime(): void
    {
        $consumer = new RedisEventConsumer(
            $this->queue,
            new EventDispatcher(),
            $this->container->get(\PDO::class),
            maxLifetimeSeconds: 0,
            log: $this->collectLogs(),
        );

        $consumer();

        $this->assertStringContainsString('max lifetime reached', end($this->logs));
    }

    private function publish(Event $event): void
    {
        $this->container->get(RedisEventPublisher::class)->publish($event);
    }

    private function event(string $invoiceNumber): InvoiceEmittedEvent
    {
        return new InvoiceEmittedEvent(new Id(22), new \DateTime(), new InvoiceNumber($invoiceNumber));
    }

    private function buildConsumer(EventListenerInterface $listener): RedisEventConsumer
    {
        return new RedisEventConsumer(
            $this->queue,
            new EventDispatcher([InvoiceEmittedEvent::class => [$listener]]),
            $this->container->get(\PDO::class),
            log: $this->collectLogs(),
        );
    }

    private function collectLogs(): \Closure
    {
        return function (string $line): void {
            $this->logs[] = $line;
        };
    }

    private function recordingListener(bool $fail = false): EventListenerInterface
    {
        return new class ($fail) implements EventListenerInterface {
            public array $events = [];

            public function __construct(private readonly bool $fail)
            {
            }

            public function __invoke(Event $event): void
            {
                $this->events[] = $event;
                if ($this->fail) {
                    throw new \RuntimeException('rendering failed');
                }
            }
        };
    }

    private function assertQueueSizes(int $events, int $processing, int $failed): void
    {
        $this->assertSame(
            ['events' => $events, 'processing' => $processing, 'failed' => $failed],
            [
                'events' => $this->queue->size(RedisEventQueue::EVENTS),
                'processing' => $this->queue->size(RedisEventQueue::PROCESSING),
                'failed' => $this->queue->size(RedisEventQueue::FAILED),
            ],
        );
    }
}
