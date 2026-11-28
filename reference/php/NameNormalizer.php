<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use InvalidArgumentException;
use Normalizer;

/**
 * Turns a brand name, an alias or a shopper's text into the form names are compared in.
 *
 * The "normalized" column of the registry snapshot holds the output of this function. A
 * client that matches against the snapshot has to run its own text through the same steps,
 * in the same version, or it will miss. docs/check.md has the steps in prose, so that they
 * can be repeated in another language.
 *
 * Needs the intl and mbstring extensions.
 */
final class NameNormalizer
{
    /** Raised whenever the output for any input changes. A snapshot says which version made it. */
    public const VERSION = 1;

    /** Lower case letters that Unicode does not decompose into a base letter and a mark. */
    private const FOLD = [
        'ß' => 'ss',
        'æ' => 'ae',
        'œ' => 'oe',
        'ø' => 'o',
        'đ' => 'd',
        'ð' => 'd',
        'ł' => 'l',
        'þ' => 'th',
        'ı' => 'i',
        'ς' => 'σ', // final sigma, so that the result does not depend on how a runtime lower-cases Σ
    ];

    public static function normalize(string $name): string
    {
        if (preg_match('//u', $name) !== 1) {
            throw new InvalidArgumentException('name is not valid UTF-8');
        }

        // 1. Trade mark and service mark signs go first. NFKC would turn them into the letters TM and SM.
        $s = str_replace(["\u{2122}", "\u{2120}"], ' ', $name);

        // 2. Compatibility forms: full width letters, ligatures, superscripts.
        $s = Normalizer::normalize($s, Normalizer::FORM_KC);

        // 3. Lower case, by the Unicode default mapping. No locale is involved.
        $s = mb_strtolower($s, 'UTF-8');

        // 4. Letters with no decomposition.
        $s = strtr($s, self::FOLD);

        // 5. Diacritics on Latin and Greek letters: decompose, drop the marks U+0300 to
        //    U+036F that follow such a letter, recompose. Other scripts keep their marks.
        $s = Normalizer::normalize($s, Normalizer::FORM_D);
        $s = preg_replace('/([\p{Latin}\p{Greek}])[\x{0300}-\x{036F}]+/u', '$1', $s);
        $s = Normalizer::normalize($s, Normalizer::FORM_C);

        // 6. An ampersand is the word "and".
        $s = str_replace('&', ' and ', $s);

        // 7. Apostrophes and full stops vanish and join what they separated.
        $s = preg_replace('/[\'.`\x{00B4}\x{02BC}\x{2018}\x{2019}]/u', '', $s);

        // 8. Everything that is not a letter, a digit or a mark becomes a space.
        $s = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', $s);

        // 9. One space between words, none at the ends.
        return trim($s);
    }
}
