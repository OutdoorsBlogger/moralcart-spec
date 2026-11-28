<?php

declare(strict_types=1);

namespace MoralCart\Spec;

/**
 * Domains as MoralCart compares them: the registrable domain, in ASCII lower case.
 *
 * THIS REFERENCE KNOWS ONLY THE DEFAULT RULE of the Public Suffix List: the registrable
 * domain is the last two labels. That is right for every name in the test cases, which end
 * in ".example", and wrong for a name under a suffix such as "co.uk" or "myshopify.com".
 * A real implementation uses the Public Suffix List with both of its sections, ICANN and
 * PRIVATE, as the MoralCart registry does.
 */
final class Domain
{
    /** The host of a domain or URL in lower case, or null when there is none. */
    public static function host(string $value): ?string
    {
        $value = strtolower(trim($value));
        if (str_contains($value, '://')) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        } else {
            $value = preg_replace('~[/:?#].*$~', '', $value);
        }
        $value = rtrim($value, '.');
        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $value) === 1 ? $value : null;
    }

    /** The registrable domain of a domain or URL, by the default rule only. */
    public static function registrable(string $value): ?string
    {
        $host = self::host($value);
        if ($host === null) {
            return null;
        }
        return implode('.', array_slice(explode('.', $host), -2));
    }

    /** True when the value is written exactly as a registrable domain is stored. */
    public static function isRegistrable(string $value): bool
    {
        return self::registrable($value) === $value;
    }
}
