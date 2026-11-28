<?php

declare(strict_types=1);

namespace MoralCart\Spec;

/**
 * GTINs as MoralCart writes and compares them: 14 digits, padded on the left with zeros,
 * with a valid check digit.
 */
final class Gtin
{
    /**
     * The 14 digit form of a GTIN-8, GTIN-12 (UPC), GTIN-13 (EAN) or GTIN-14.
     * Null when the value is not one of those lengths, has a character that is not a
     * digit, or fails its check digit. Spaces and hyphens are not accepted: a caller
     * that reads barcodes from a page strips them first.
     */
    public static function normalize(string $value): ?string
    {
        if (preg_match('/^(?:[0-9]{8}|[0-9]{12,14})$/', $value) !== 1) {
            return null;
        }
        $padded = str_pad($value, 14, '0', STR_PAD_LEFT);
        return self::hasValidCheckDigit($padded) ? $padded : null;
    }

    /** True when the last of 14 digits is the GS1 check digit of the first 13. */
    public static function hasValidCheckDigit(string $fourteenDigits): bool
    {
        if (preg_match('/^[0-9]{14}$/', $fourteenDigits) !== 1) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 13; $i++) {
            // Counted from the left of the 14 digit form, the odd places weigh 3.
            $sum += (int) $fourteenDigits[$i] * ($i % 2 === 0 ? 3 : 1);
        }
        return (10 - $sum % 10) % 10 === (int) $fourteenDigits[13];
    }
}
