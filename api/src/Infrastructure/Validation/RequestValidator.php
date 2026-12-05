<?php

namespace App\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;

final class RequestValidator
{
    public static function nullableDate(string $field, mixed $value): ?\DateTime
    {
        if (null === $value) {
            return null;
        }

        $date = is_string($value) ? \DateTime::createFromFormat('!Y-m-d', $value) : false;
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field, 'must be a date as YYYY-MM-DD, or null');
        }

        return $date;
    }
}
