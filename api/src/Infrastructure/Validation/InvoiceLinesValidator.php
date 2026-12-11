<?php

namespace App\Infrastructure\Validation;

use App\Domain\Exception\InvalidArgumentException;
use App\Domain\Exception\MissingMandatoryParameterException;

final class InvoiceLinesValidator
{
    private const LINE_PARAMETERS = ['amount', 'concept', 'quantity', 'vat_percent'];

    public static function guard(mixed $lines): void
    {
        if (!is_array($lines) || !array_is_list($lines)) {
            throw new InvalidArgumentException('lines', 'must be a list of lines');
        }

        foreach ($lines as $lineNumber => $line) {
            foreach (self::LINE_PARAMETERS as $parameter) {
                if (!is_array($line) || !self::hasValue($line, $parameter)) {
                    throw new MissingMandatoryParameterException("$parameter (in the line $lineNumber)");
                }
            }
            if (!is_numeric($line['equivalence_surcharge_percent'] ?? 0)) {
                throw new InvalidArgumentException(
                    "equivalence_surcharge_percent (in the line $lineNumber)",
                    'must be a number',
                );
            }
        }
    }

    private static function hasValue(array $line, string $parameter): bool
    {
        if ('vat_percent' === $parameter) {
            return isset($line[$parameter]) && is_numeric($line[$parameter]);
        }

        return !empty($line[$parameter]);
    }
}
