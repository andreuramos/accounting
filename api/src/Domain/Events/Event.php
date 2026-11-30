<?php

namespace App\Domain\Events;

abstract class Event implements \JsonSerializable
{
    public function __construct(
        protected readonly string $name,
        private readonly \DateTimeInterface $timestamp,
    ) {
    }

    abstract public static function fromArray(array $payload): self;

    public function name(): string
    {
        return $this->name;
    }
}
