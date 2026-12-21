<?php

namespace Test\Unit\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Deductibility;
use App\Domain\ValueObject\Language;
use App\Infrastructure\Validation\RequestValidator;
use PHPUnit\Framework\TestCase;

class RequestValidatorTest extends TestCase
{
    public function test_parses_a_date_at_midnight(): void
    {
        $this->assertEquals(new \DateTime('2026-12-01 00:00:00'), RequestValidator::nullableDate('paid_on', '2026-12-01'));
    }

    public function test_null_is_no_date(): void
    {
        $this->assertNull(RequestValidator::nullableDate('paid_on', null));
    }

    /** @dataProvider invalidDates */
    public function test_rejects_anything_but_a_date(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('paid_on: must be a date as YYYY-MM-DD, or null');

        RequestValidator::nullableDate('paid_on', $value);
    }

    public function invalidDates(): array
    {
        return [
            'empty' => [''],
            'not a date' => ['yesterday'],
            'day first' => ['01-12-2026'],
            'with time' => ['2026-12-01 10:00'],
            'impossible day' => ['2026-02-30'],
            'number' => [20261201],
            'boolean' => [true],
        ];
    }

    public function test_trims_a_text(): void
    {
        $this->assertSame('Bar Moix', RequestValidator::optionalText('name', ['name' => ' Bar Moix ']));
    }

    public function test_a_missing_text_is_null(): void
    {
        $this->assertNull(RequestValidator::optionalText('name', []));
    }

    /** @dataProvider invalidTexts */
    public function test_rejects_a_text_sent_without_content(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('name: must be a non-empty text');

        RequestValidator::optionalText('name', ['name' => $value]);
    }

    public function invalidTexts(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'blank' => ['  '],
            'number' => [7],
            'list' => [['Bar Moix']],
        ];
    }

    public function test_parses_a_language(): void
    {
        $this->assertSame(Language::Catalan, RequestValidator::optionalLanguage('language', ['language' => 'ca']));
    }

    public function test_a_missing_language_is_null(): void
    {
        $this->assertNull(RequestValidator::optionalLanguage('language', []));
    }

    public function test_rejects_an_unknown_language(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('language: must be one of es, ca, en');

        RequestValidator::optionalLanguage('language', ['language' => 'fr']);
    }

    public function test_only_a_nullable_language_accepts_null(): void
    {
        $this->assertNull(RequestValidator::nullableLanguage('language', ['language' => null]));

        $this->expectException(InvalidArgumentException::class);

        RequestValidator::optionalLanguage('language', ['language' => null]);
    }

    public function test_no_deductibility_when_neither_field_is_given(): void
    {
        $this->assertNull(RequestValidator::optionalDeductibility(['category' => 'fixed']));
    }

    public function test_reads_the_flag_and_the_trimmed_reason(): void
    {
        $this->assertEquals(new Deductibility(true), RequestValidator::optionalDeductibility(['deductible' => true]));
        $this->assertEquals(
            new Deductibility(false, 'Personal vehicle'),
            RequestValidator::optionalDeductibility(['deductible' => false, 'non_deductible_reason' => ' Personal vehicle ']),
        );
        $this->assertEquals(
            new Deductibility(false),
            RequestValidator::optionalDeductibility(['deductible' => false, 'non_deductible_reason' => null]),
        );
    }

    /** @dataProvider invalidDeductibilities */
    public function test_rejects_an_invalid_deductibility(array $content, string $error): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($error);

        RequestValidator::optionalDeductibility($content);
    }

    public static function invalidDeductibilities(): array
    {
        return [
            'flag as text' => [['deductible' => 'no'], 'deductible: must be true or false'],
            'flag null' => [['deductible' => null], 'deductible: must be true or false'],
            'reason alone' => [
                ['non_deductible_reason' => 'No invoice'],
                'non_deductible_reason: goes with deductible set to false',
            ],
            'reason of a deductible expense' => [
                ['deductible' => true, 'non_deductible_reason' => 'No invoice'],
                'non_deductible_reason: only a non-deductible expense has one',
            ],
            'blank reason' => [
                ['deductible' => false, 'non_deductible_reason' => ' '],
                'non_deductible_reason: must be a non-empty text',
            ],
        ];
    }
}
