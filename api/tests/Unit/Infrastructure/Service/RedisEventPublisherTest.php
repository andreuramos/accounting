<?php

namespace Test\Unit\Infrastructure\Service;

use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use App\Infrastructure\Service\RedisEventPublisher;
use App\Infrastructure\Service\RedisEventQueue;
use PHPUnit\Framework\TestCase;
use Predis\Client;

class RedisEventPublisherTest extends TestCase
{
    public function test_an_event_that_cannot_reach_redis_is_logged_with_its_data(): void
    {
        $logs = [];
        $unreachableRedis = new Client(['host' => '127.0.0.1', 'port' => 1]);
        $publisher = new RedisEventPublisher(
            new RedisEventQueue($unreachableRedis),
            function (string $line) use (&$logs): void {
                $logs[] = $line;
            },
        );

        $publisher->publish(new InvoiceEmittedEvent(
            new Id(22),
            new \DateTime('2027-01-01 10:00:00'),
            new InvoiceNumber('2027-00001'),
        ));

        $this->assertCount(1, $logs);
        $this->assertStringContainsString('"name":"InvoiceEmitted"', $logs[0]);
        $this->assertStringContainsString('"accountId":"22"', $logs[0]);
        $this->assertStringContainsString('"invoiceNumber":"2027-00001"', $logs[0]);
        $this->assertStringContainsString('Connection refused', $logs[0]);
    }
}
