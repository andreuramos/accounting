<?php

namespace Test\Unit\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\MissingMandatoryParameterException;
use App\Infrastructure\Validation\InvoiceLinesValidator;
use PHPUnit\Framework\TestCase;

class InvoiceLinesValidatorTest extends TestCase
{
    private const LINE = ['concept' => "Malt", 'quantity' => 1, 'amount' => 100_00, 'vat_percent' => 21];

    public function test_accepts_complete_lines(): void
    {
        $this->expectNotToPerformAssertions();

        InvoiceLinesValidator::guard([self::LINE, ['vat_percent' => 0] + self::LINE]);
    }

    /** @dataProvider notLists */
    public function test_rejects_lines_that_are_not_a_list(mixed $lines): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('lines: must be a list of lines');

        InvoiceLinesValidator::guard($lines);
    }

    public static function notLists(): array
    {
        return [
            'text' => ["Malt"],
            'a single line' => [self::LINE],
        ];
    }

    /** @dataProvider mandatoryParameters */
    public function test_names_the_missing_parameter_and_its_line(string $parameter): void
    {
        $incomplete = self::LINE;
        unset($incomplete[$parameter]);

        $this->expectException(MissingMandatoryParameterException::class);
        $this->expectExceptionMessage("$parameter (in the line 1)");

        InvoiceLinesValidator::guard([self::LINE, $incomplete]);
    }

    public static function mandatoryParameters(): array
    {
        return [['concept'], ['quantity'], ['amount'], ['vat_percent']];
    }

    public function test_rejects_an_equivalence_surcharge_that_is_not_a_number(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('equivalence_surcharge_percent (in the line 0): must be a number');

        InvoiceLinesValidator::guard([['equivalence_surcharge_percent' => 'high'] + self::LINE]);
    }
}
