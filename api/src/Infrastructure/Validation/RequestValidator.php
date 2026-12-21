<?php

namespace App\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\ExpenseCategory;
use App\Domain\ValueObject\Language;

final class RequestValidator
{
    public static function nullableDate(string $field, mixed $value): ?\DateTime
    {
        if (null === $value) {
            return null;
        }

        return self::parseDate($value) ?? throw new InvalidArgumentException(
            $field,
            'must be a date as YYYY-MM-DD, or null',
        );
    }

    public static function date(string $field, mixed $value): \DateTime
    {
        return self::parseDate($value) ?? throw new InvalidArgumentException($field, 'must be a date as YYYY-MM-DD');
    }

    private static function parseDate(mixed $value): ?\DateTime
    {
        $date = is_string($value) ? \DateTime::createFromFormat('!Y-m-d', $value) : false;

        return false === $date || $date->format('Y-m-d') !== $value ? null : $date;
    }

    public static function positiveInteger(string $field, mixed $value): int
    {
        if (!is_int($value) || $value <= 0) {
            throw new InvalidArgumentException($field, 'must be a whole number greater than 0');
        }

        return $value;
    }

    public static function expenseCategory(string $field, mixed $value): ExpenseCategory
    {
        $category = is_string($value) ? ExpenseCategory::tryFrom($value) : null;
        if (null === $category) {
            $values = array_column(ExpenseCategory::cases(), 'value');
            throw new InvalidArgumentException($field, 'must be one of ' . implode(', ', $values));
        }

        return $category;
    }

    // a reason alone is refused: it only makes sense next to the flag it explains
    public static function optionalDeductibility(array $content): ?Deductibility
    {
        $reason = isset($content['non_deductible_reason'])
            ? self::text('non_deductible_reason', $content['non_deductible_reason'])
            : null;
        if (!array_key_exists('deductible', $content)) {
            if (null !== $reason) {
                throw new InvalidArgumentException('non_deductible_reason', 'goes with deductible set to false');
            }

            return null;
        }
        if (!is_bool($content['deductible'])) {
            throw new InvalidArgumentException('deductible', 'must be true or false');
        }

        return new Deductibility($content['deductible'], $reason);
    }

    public static function optionalLanguage(string $field, array $content): ?Language
    {
        if (!array_key_exists($field, $content)) {
            return null;
        }

        $language = is_string($content[$field]) ? Language::tryFrom($content[$field]) : null;
        if (null === $language) {
            $codes = array_column(Language::cases(), 'value');
            throw new InvalidArgumentException($field, 'must be one of ' . implode(', ', $codes));
        }

        return $language;
    }

    public static function nullableLanguage(string $field, array $content): ?Language
    {
        return isset($content[$field]) ? self::optionalLanguage($field, $content) : null;
    }

    public static function optionalText(string $field, array $content): ?string
    {
        if (!array_key_exists($field, $content)) {
            return null;
        }

        return self::text($field, $content[$field]);
    }

    public static function text(string $field, mixed $value): string
    {
        if (!is_string($value) || '' === trim($value)) {
            throw new InvalidArgumentException($field, 'must be a non-empty text');
        }

        return trim($value);
    }
}
