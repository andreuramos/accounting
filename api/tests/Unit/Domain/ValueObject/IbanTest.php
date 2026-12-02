<?php

namespace Test\Unit\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\ValueObject\Iban;
use PHPUnit\Framework\TestCase;

class IbanTest extends TestCase
{
    public function test_accepts_ibans_of_any_country(): void
    {
        $this->assertSame('ES9121000418450200051332', (new Iban('ES9121000418450200051332'))->value);
        $this->assertSame('GB82WEST12345698765432', (new Iban('GB82WEST12345698765432'))->value);
        $this->assertSame('NO9386011117947', (new Iban('NO9386011117947'))->value);
    }

    public function test_ignores_spaces_and_case(): void
    {
        $iban = new Iban(' es91 2100 0418 4502 0005 1332 ');

        $this->assertSame('ES9121000418450200051332', $iban->value);
    }

    public function test_formats_in_groups_of_four(): void
    {
        $this->assertSame('ES91 2100 0418 4502 0005 1332', (new Iban('ES9121000418450200051332'))->formatted());
        $this->assertSame('NO93 8601 1117 947', (new Iban('NO9386011117947'))->formatted());
    }

    /** @dataProvider malformedIbans */
    public function test_rejects_malformed_ibans(string $iban): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Iban($iban);
    }

    public static function malformedIbans(): array
    {
        return [
            'empty' => [''],
            'no country' => ['9121000418450200051332'],
            'too short' => ['ES912100'],
            'too long' => ['ES91' . str_repeat('1', 31)],
            'symbols' => ['ES91-2100-0418-4502-0005-1332'],
        ];
    }

    public function test_rejects_wrong_check_digits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Iban('ES9221000418450200051332');
    }
}
