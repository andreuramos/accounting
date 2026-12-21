<?php

namespace App\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;

final class Deductibility
{
    public function __construct(
        public readonly bool $deductible,
        public readonly ?string $nonDeductibleReason = null,
    ) {
        if ($deductible && null !== $nonDeductibleReason) {
            throw new InvalidArgumentException('non_deductible_reason', 'only a non-deductible expense has one');
        }
    }

    public static function byDefault(bool $hasInvoice): self
    {
        return new self($hasInvoice);
    }
}
