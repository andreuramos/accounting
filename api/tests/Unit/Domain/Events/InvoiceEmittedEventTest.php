<?php

namespace Test\Unit\Domain\Events;

use App\Domain\Events\InvoiceEmittedEvent;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;
use PHPUnit\Framework\TestCase;

class InvoiceEmittedEventTest extends TestCase
{
    public function test_survives_json_round_trip(): void
    {
        $event = new InvoiceEmittedEvent(
            new Id(22),
            new \DateTime('2023-06-29 10:11:12'),
            new InvoiceNumber('20230001'),
        );

        $payload = json_decode(json_encode($event), true);
        $restored = InvoiceEmittedEvent::fromArray($payload);

        $this->assertSame('InvoiceEmitted', $restored->name());
        $this->assertSame(22, $restored->accountId()->getInt());
        $this->assertSame('20230001', (string) $restored->invoiceNumber());
        $this->assertEquals($payload, $restored->jsonSerialize());
    }
}
