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

    // a simplified invoice's lines are totals per VAT rate: a base, no quantity nor surcharge
    public static function guardSimplified(mixed $lines): void
    {
        if (!is_array($lines) || !array_is_list($lines) || [] === $lines) {
            throw new InvalidArgumentException('lines', 'must be a list of lines');
        }

        foreach ($lines as $lineNumber => $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException("line $lineNumber", 'must be a line');
            }
            RequestValidator::positiveInteger("amount (in the line $lineNumber)", $line['amount'] ?? null);
            if (!isset($line['vat_percent']) || !is_numeric($line['vat_percent'])) {
                throw new MissingMandatoryParameterException("vat_percent (in the line $lineNumber)");
            }
            $surcharge = $line['equivalence_surcharge_percent'] ?? 0;
            if (!is_numeric($surcharge) || 0.0 !== (float) $surcharge) {
                throw new InvalidArgumentException(
                    "equivalence_surcharge_percent (in the line $lineNumber)",
                    'a simplified invoice has no equivalence surcharge',
                );
            }
            if (array_key_exists('concept', $line)) {
                RequestValidator::text("concept (in the line $lineNumber)", $line['concept']);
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
