<?php

namespace App\Infrastructure\Service;

use App\Domain\ValueObject\Language;
use App\Domain\ValueObject\Money;
use App\Domain\ValueObject\Percentage;

class LocalizedFormatter
{
    private const NON_BREAKING_SPACE = "\u{00A0}";

    public function __construct(private readonly Language $language)
    {
    }

    public function date(\DateTimeInterface $date): string
    {
        return match ($this->language) {
            Language::Spanish, Language::Catalan => $date->format('d/m/Y'),
            Language::English => $date->format('j F Y'),
        };
    }

    public function money(Money $money): string
    {
        $amount = $this->number($money->amountCents / 100);

        return match ($this->language) {
            Language::Spanish, Language::Catalan => $amount . self::NON_BREAKING_SPACE . '€',
            Language::English => "€$amount",
        };
    }

    public function percentage(Percentage $percentage): string
    {
        $value = $this->number($percentage->value);

        return match ($this->language) {
            Language::Spanish, Language::Catalan => $value . self::NON_BREAKING_SPACE . '%',
            Language::English => "$value%",
        };
    }

    private function number(float $value): string
    {
        return match ($this->language) {
            Language::Spanish, Language::Catalan => number_format($value, 2, ',', '.'),
            Language::English => number_format($value, 2, '.', ','),
        };
    }
}
