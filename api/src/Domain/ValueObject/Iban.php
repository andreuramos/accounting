<?php

namespace App\Domain\ValueObject;

use App\Domain\Exception\InvalidArgumentException;

class Iban
{
    private const FORMAT = '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/';

    public readonly string $value;

    public function __construct(string $iban)
    {
        $compact = strtoupper(preg_replace('/\s+/', '', $iban));
        if (!preg_match(self::FORMAT, $compact)) {
            throw new InvalidArgumentException('iban', 'IBAN format is not valid');
        }
        if (1 !== $this->mod97($compact)) {
            throw new InvalidArgumentException('iban', 'IBAN check digits do not match');
        }
        $this->value = $compact;
    }

    public function formatted(): string
    {
        return implode(' ', str_split($this->value, 4));
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private function mod97(string $iban): int
    {
        $rearranged = substr($iban, 4) . substr($iban, 0, 4);
        $remainder = 0;
        foreach (str_split($rearranged) as $character) {
            $digits = ctype_alpha($character) ? (string) (ord($character) - ord('A') + 10) : $character;
            foreach (str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder;
    }
}
