<?php
/**
 * Signing and verifying a list as docs/signing.md defines it.
 *
 * signingInput() needs only Jcs.php. sign() and verify() need the sodium functions,
 * from the PHP sodium extension or from a polyfill.
 *
 * verify() answers one question: was this exact list signed by the holder of the key
 * named in its signature member? Whether that key belongs to the publisher named in
 * the list is a separate check that the caller has to make.
 */

declare(strict_types=1);

namespace MoralCart\Spec;

use InvalidArgumentException;
use SodiumException;
use stdClass;

require_once __DIR__ . '/Jcs.php';

final class ListSignature
{
    public const ALG = 'ed25519';

    /** The exact bytes a list signature covers: the list without its signature member, in RFC 8785 form. */
    public static function signingInput(stdClass $list): string
    {
        $unsigned = clone $list;
        unset($unsigned->signature);
        return Jcs::canonicalize($unsigned);
    }

    /**
     * A copy of the list with a fresh signature member.
     *
     * @param string $seed The 32 byte Ed25519 private key (the seed), as raw bytes.
     */
    public static function sign(stdClass $list, string $seed): stdClass
    {
        if (strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new InvalidArgumentException('the private key must be 32 bytes');
        }
        $pair = sodium_crypto_sign_seed_keypair($seed);
        $signature = new stdClass();
        $signature->alg = self::ALG;
        $signature->key = self::encode(sodium_crypto_sign_publickey($pair));
        $signature->sig = self::encode(sodium_crypto_sign_detached(self::signingInput($list), sodium_crypto_sign_secretkey($pair)));

        $signed = clone $list;
        unset($signed->signature); // so the new member always comes last
        $signed->signature = $signature;
        return $signed;
    }

    /** True when the list carries a signature that verifies against the key named in it. */
    public static function verify(stdClass $list): bool
    {
        $signature = $list->signature ?? null;
        if (
            !$signature instanceof stdClass
            || ($signature->alg ?? null) !== self::ALG
            || !is_string($signature->key ?? null)
            || !is_string($signature->sig ?? null)
        ) {
            return false;
        }
        try {
            $key = sodium_base642bin($signature->key, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $sig = sodium_base642bin($signature->sig, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return false;
        }
        if (strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        return sodium_crypto_sign_verify_detached($sig, self::signingInput($list), $key);
    }

    /** Base64url without padding. */
    private static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
