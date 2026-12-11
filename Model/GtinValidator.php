<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Model;

use InvalidArgumentException;

class GtinValidator
{
    private const ALLOWED_LENGTHS = [8, 12, 13, 14];

    public function normalizeAndValidate(string $rawGtin): string
    {
        $gtin = trim($rawGtin);

        if ($gtin === '' || !ctype_digit($gtin)) {
            throw new InvalidArgumentException(sprintf('GTIN "%s" must contain digits only.', $rawGtin));
        }

        $length = strlen($gtin);
        if (!in_array($length, self::ALLOWED_LENGTHS, true)) {
            throw new InvalidArgumentException(
                sprintf('GTIN "%s" has invalid length (%d); expected 8, 12, 13, or 14 digits.', $gtin, $length)
            );
        }

        $expectedCheckDigit = $this->calculateCheckDigit(substr($gtin, 0, -1));
        $actualCheckDigit = (int) substr($gtin, -1);

        if ($expectedCheckDigit !== $actualCheckDigit) {
            throw new InvalidArgumentException(
                sprintf('GTIN "%s" failed check-digit verification (expected %d, got %d).', $gtin, $expectedCheckDigit, $actualCheckDigit)
            );
        }

        return $gtin;
    }

    public function calculateCheckDigit(string $bodyDigits): int
    {
        $reversed = strrev($bodyDigits);
        $sum = 0;

        for ($i = 0, $len = strlen($reversed); $i < $len; $i++) {
            $digit = (int) $reversed[$i];
            $weight = ($i % 2 === 0) ? 3 : 1;
            $sum += $digit * $weight;
        }

        return (10 - ($sum % 10)) % 10;
    }
}
