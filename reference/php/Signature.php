<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use RuntimeException;

/**
 * Signing and checking a list version. docs/signing.md has the rules.
 *
 * What is signed is the bytes of the file exactly as served. Nothing is parsed, sorted or
 * rewritten first. The signature is kept beside the file, in a small JSON document at the
 * file's address with ".sig" added.
 *
 * Needs the sodium extension.
 */
final class Signature
{
    public const OK = 'ok';
    public const MALFORMED = 'malformed';
    public const UNKNOWN_KEY = 'unknown_key';
    public const BAD_SIGNATURE = 'bad_signature';

    /**
     * The text of the ".sig" document for a file.
     *
     * @param string $fileBytes the list file exactly as it will be served
     * @param string $secretKey 64 bytes, as sodium_crypto_sign_secretkey() returns them
     */
    public static function sign(string $fileBytes, string $secretKey): string
    {
        $document = [
            'alg' => 'ed25519',
            'key' => self::encode(sodium_crypto_sign_publickey_from_secretkey($secretKey)),
            'sig' => self::encode(sodium_crypto_sign_detached($fileBytes, $secretKey)),
        ];
        return json_encode($document, JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * Checks a file against its ".sig" document and the publisher's keys.
     *
     * @param string $fileBytes the list file exactly as it was served, after any
     *     Content-Encoding such as gzip is removed
     * @param string $sigDocument the text served at the file's address with ".sig" added
     * @param list<string> $publisherKeys the publisher's public keys, each 32 bytes as
     *     base64url without padding. Retired keys are included: an old version stays signed
     *     with the key of its day.
     * @return string one of OK, MALFORMED, UNKNOWN_KEY, BAD_SIGNATURE
     */
    public static function verify(string $fileBytes, string $sigDocument, array $publisherKeys): string
    {
        $document = json_decode($sigDocument, true);
        if (!is_array($document) || ($document['alg'] ?? null) !== 'ed25519'
            || !is_string($document['key'] ?? null) || !is_string($document['sig'] ?? null)) {
            return self::MALFORMED;
        }
        $key = self::decode($document['key'], SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        $signature = self::decode($document['sig'], SODIUM_CRYPTO_SIGN_BYTES);
        if ($key === null || $signature === null) {
            return self::MALFORMED;
        }
        // Keys are compared as text. Each key has one spelling, which decode() enforces.
        if (!in_array($document['key'], $publisherKeys, true)) {
            return self::UNKNOWN_KEY;
        }
        return sodium_crypto_sign_verify_detached($signature, $fileBytes, $key) ? self::OK : self::BAD_SIGNATURE;
    }

    /**
     * A key pair from a 32 byte seed. The same seed always gives the same pair.
     *
     * @return array{public: string, secret: string} the public key as base64url, the secret key as 64 raw bytes
     */
    public static function keypairFromSeed(string $seed): array
    {
        if (strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new RuntimeException('a seed is 32 bytes');
        }
        $pair = sodium_crypto_sign_seed_keypair($seed);
        return [
            'public' => self::encode(sodium_crypto_sign_publickey($pair)),
            'secret' => sodium_crypto_sign_secretkey($pair),
        ];
    }

    /** Base64url without padding. */
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Bytes from base64url without padding, or null unless the text is the one spelling of
     * exactly $length bytes. A spelling with stray bits in its last character is refused, so
     * that a key can be compared as text.
     */
    public static function decode(string $text, int $length): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $text) !== 1) {
            return null;
        }
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);
        if ($bytes === false || strlen($bytes) !== $length || self::encode($bytes) !== $text) {
            return null;
        }
        return $bytes;
    }
}
