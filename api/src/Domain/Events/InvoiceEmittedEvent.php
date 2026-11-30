<?php

namespace App\Domain\Events;

use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\InvoiceNumber;

class InvoiceEmittedEvent extends Event
{
    public const NAME = "InvoiceEmitted";

    public function __construct(
        private readonly Id $accountId,
        private \DateTime $timestamp,
        private InvoiceNumber $invoiceNumber,
    ) {
        parent::__construct(self::NAME, $timestamp);
    }

    public static function fromArray(array $payload): self
    {
        return new self(
            new Id((int) $payload['accountId']),
            new \DateTime($payload['timestamp']),
            new InvoiceNumber($payload['invoiceNumber']),
        );
    }

    public function accountId(): Id
    {
        return $this->accountId;
    }

    public function invoiceNumber(): InvoiceNumber
    {
        return $this->invoiceNumber;
    }

    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'accountId' => (string)$this->accountId,
            'timestamp' => $this->timestamp->format('Y-m-d H:i:s'),
            'invoiceNumber' => (string)$this->invoiceNumber,
        ];
    }
}
