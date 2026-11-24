<?php
/**
 * RFC 8785 JSON Canonicalization Scheme (JCS) in plain PHP.
 *
 * Reference implementation for list signing (see docs/signing.md). It needs PHP 8.1
 * or later and nothing outside the PHP core.
 *
 * Input is decoded JSON as json_decode() returns it WITHOUT the associative flag: a
 * JSON object is a stdClass and a JSON array is a PHP list. Other arrays are refused,
 * because an empty PHP array cannot say whether it was {} or [].
 *
 * Two limits that come from PHP, not from the RFC:
 *
 * - Duplicate member names are not detected. json_decode() silently keeps the last
 *   one, so a caller that has to reject duplicates must do so before decoding.
 * - A member name that starts with U+0000 cannot be held in a stdClass, so
 *   json_decode() refuses such a document. No list member has a name like that.
 */

declare(strict_types=1);

namespace MoralCart\Spec;

use InvalidArgumentException;
use RuntimeException;
use stdClass;

final class Jcs
{
    /** Largest magnitude at which every integer is still an exact IEEE 754 double. */
    private const MAX_EXACT_INT = 9007199254740992;

    /** Canonical form of a JSON text, as UTF-8 bytes. */
    public static function canonicalizeJson(string $json): string
    {
        return self::canonicalize(json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }

    /** Canonical form of a decoded JSON value, as UTF-8 bytes. */
    public static function canonicalize(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return self::number($value);
        }
        if (is_string($value)) {
            return self::string($value);
        }
        if (is_array($value)) {
            if (!array_is_list($value)) {
                throw new InvalidArgumentException('JSON objects must be stdClass, not associative arrays');
            }
            return '[' . implode(',', array_map([self::class, 'canonicalize'], $value)) . ']';
        }
        if ($value instanceof stdClass) {
            // The array cast keeps every member name. Numeric names come back as
            // integers, hence the string cast below.
            $members = [];
            foreach ((array) $value as $name => $member) {
                $name = (string) $name;
                $members[] = [self::utf16($name), self::string($name) . ':' . self::canonicalize($member)];
            }
            // Members are ordered by the UTF-16 code units of their names. Comparing
            // the big-endian UTF-16 bytes gives exactly that order.
            usort($members, static fn(array $a, array $b): int => strcmp($a[0], $b[0]));
            return '{' . implode(',', array_column($members, 1)) . '}';
        }
        throw new InvalidArgumentException('not a JSON value: ' . get_debug_type($value));
    }

    /** A string as ECMAScript's JSON.stringify() writes it. */
    private static function string(string $s): string
    {
        // The u modifier makes PCRE check the subject: it refuses invalid UTF-8,
        // which includes encoded surrogates.
        if (preg_match('//u', $s) !== 1) {
            throw new InvalidArgumentException('string is not valid UTF-8');
        }
        static $escapes = null;
        if ($escapes === null) {
            $escapes = ['"' => '\\"', '\\' => '\\\\'];
            for ($i = 0; $i < 0x20; $i++) {
                $escapes[chr($i)] = sprintf('\\u%04x', $i);
            }
            $escapes["\x08"] = '\\b';
            $escapes["\t"] = '\\t';
            $escapes["\n"] = '\\n';
            $escapes["\f"] = '\\f';
            $escapes["\r"] = '\\r';
        }
        return '"' . strtr($s, $escapes) . '"';
    }

    /** A number as ECMAScript's Number.prototype.toString() writes it. */
    private static function number(int|float $n): string
    {
        if (is_int($n)) {
            if ($n >= -self::MAX_EXACT_INT && $n <= self::MAX_EXACT_INT) {
                return (string) $n;
            }
            // JSON numbers are doubles. A larger integer is written the way a
            // double would be.
            $n = (float) $n;
        }
        if (is_nan($n) || is_infinite($n)) {
            throw new InvalidArgumentException('NaN and Infinity are not JSON numbers');
        }
        if ($n == 0.0) {
            return '0'; // also covers minus zero
        }

        // The value is 0.DIGITS times 10 to the power $point.
        [$digits, $point] = self::shortestDigits(abs($n));
        $count = strlen($digits);
        $sign = $n < 0 ? '-' : '';

        if ($count <= $point && $point <= 21) {
            return $sign . $digits . str_repeat('0', $point - $count);
        }
        if (0 < $point && $point <= 21) {
            return $sign . substr($digits, 0, $point) . '.' . substr($digits, $point);
        }
        if (-6 < $point && $point <= 0) {
            return $sign . '0.' . str_repeat('0', -$point) . $digits;
        }
        $exponent = $point - 1;
        $mantissa = $count === 1 ? $digits : $digits[0] . '.' . substr($digits, 1);
        return $sign . $mantissa . 'e' . ($exponent < 0 ? '-' : '+') . abs($exponent);
    }

    /**
     * The shortest decimal digits that read back as the same double, and the position
     * of the decimal point relative to them.
     *
     * @return array{0: string, 1: int}
     */
    private static function shortestDigits(float $positive): array
    {
        // PHP writes the shortest round-trip form only when serialize_precision is
        // -1. Hosts can and do set it to something else, so set it for this call.
        $previous = ini_set('serialize_precision', '-1');
        if ($previous === false) {
            throw new RuntimeException('cannot set serialize_precision');
        }
        try {
            $text = json_encode($positive, JSON_THROW_ON_ERROR);
        } finally {
            ini_set('serialize_precision', $previous);
        }

        if (preg_match('/^(\d+)(?:\.(\d+))?(?:e([+-]?\d+))?$/i', $text, $m) !== 1) {
            throw new RuntimeException('unexpected number format: ' . $text);
        }
        $whole = $m[1];
        $digits = $whole . ($m[2] ?? '');
        $point = strlen($whole) + (int) ($m[3] ?? 0);

        $leading = strspn($digits, '0');
        $digits = rtrim(substr($digits, $leading), '0');
        $point -= $leading;

        if ($digits === '' || (float) ('0.' . $digits . 'e' . $point) !== $positive) {
            throw new RuntimeException('number does not round-trip: ' . $text);
        }
        return [$digits, $point];
    }

    /** Valid UTF-8 to big-endian UTF-16. */
    private static function utf16(string $s): string
    {
        if (preg_match('//u', $s) !== 1) {
            throw new InvalidArgumentException('member name is not valid UTF-8');
        }
        $out = '';
        $length = strlen($s);
        for ($i = 0; $i < $length;) {
            $byte = ord($s[$i]);
            if ($byte < 0x80) {
                $code = $byte;
                $i += 1;
            } elseif ($byte < 0xE0) {
                $code = (($byte & 0x1F) << 6) | (ord($s[$i + 1]) & 0x3F);
                $i += 2;
            } elseif ($byte < 0xF0) {
                $code = (($byte & 0x0F) << 12) | ((ord($s[$i + 1]) & 0x3F) << 6) | (ord($s[$i + 2]) & 0x3F);
                $i += 3;
            } else {
                $code = (($byte & 0x07) << 18) | ((ord($s[$i + 1]) & 0x3F) << 12)
                    | ((ord($s[$i + 2]) & 0x3F) << 6) | (ord($s[$i + 3]) & 0x3F);
                $i += 4;
            }
            if ($code >= 0x10000) {
                $code -= 0x10000;
                $out .= pack('nn', 0xD800 | ($code >> 10), 0xDC00 | ($code & 0x3FF));
            } else {
                $out .= pack('n', $code);
            }
        }
        return $out;
    }
}
