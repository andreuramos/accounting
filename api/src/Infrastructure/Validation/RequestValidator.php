<?php

namespace App\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Language;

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

        $value = $content[$field];
        if (!is_string($value) || '' === trim($value)) {
            throw new InvalidArgumentException($field, 'must be a non-empty text');
        }

        return trim($value);
    }
}
