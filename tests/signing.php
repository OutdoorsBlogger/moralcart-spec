<?php
/**
 * Checks the reference canonicalizer and the signed examples.
 *
 *   tests/jcs-vectors.json        each input must canonicalize to its expected form
 *                                 (RFC 8785 samples and cases that matter for lists).
 *   examples/signed/*.json        expected.json says for each list whether its signature
 *                                 verifies. For those that do, the signing input must
 *                                 equal the .jcs file next to the list, byte for byte.
 *
 * Canonicalization is always checked. Signatures are checked when the sodium functions
 * exist: from the PHP sodium extension, or from the polyfill that `composer install`
 * brings in for PHP builds without the extension. Without either, those checks are
 * reported as skipped, and with --require-sodium a skipped check counts as a failure.
 *
 * Usage: php tests/signing.php [--require-sodium]
 */

declare(strict_types=1);

use MoralCart\Spec\Jcs;
use MoralCart\Spec\ListSignature;

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php'; // only for the sodium polyfill
}
require $root . '/reference/php/ListSignature.php';

$requireSodium = in_array('--require-sodium', $argv, true);
$haveSodium = function_exists('sodium_crypto_sign_verify_detached');

$failures = 0;
$skipped = 0;
$line = function (string $state, string $name, string $detail) use (&$failures, &$skipped): void {
    if ($state === 'FAIL') {
        $failures++;
    }
    if ($state === 'SKIP') {
        $skipped++;
    }
    printf("  %-4s  %-34s %s\n", $state, $name, $detail);
};
$readJson = fn(string $file): mixed => json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);

// ---- Canonical JSON ----

$vectors = $readJson($root . '/tests/jcs-vectors.json');
echo 'Canonical JSON, RFC 8785 (must match the expected form): ', count($vectors), "\n";
$passed = 0;
foreach ($vectors as $vector) {
    try {
        $got = Jcs::canonicalizeJson($vector->input);
    } catch (Throwable $e) {
        $got = 'exception: ' . $e->getMessage();
    }
    if ($got === $vector->expected) {
        $passed++;
    } else {
        $line('FAIL', 'vector', $vector->name . "\n          expected " . $vector->expected . "\n          got      " . $got);
    }
}
$line($passed === count($vectors) ? 'ok' : 'FAIL', 'vectors', $passed . ' of ' . count($vectors) . ' match');

$refused = [
    'NaN' => NAN,
    'Infinity' => INF,
    'string that is not UTF-8' => "caf\xE9",
    'associative array' => ['a' => 1],
];
foreach ($refused as $name => $value) {
    try {
        Jcs::canonicalize($value);
        $line('FAIL', $name, 'accepted but should have been refused');
    } catch (InvalidArgumentException $e) {
        $line('ok', $name, 'refused');
    }
}

// The host setting that made this necessary must be left as it was found.
$before = ini_get('serialize_precision');
Jcs::canonicalize(0.7);
$line(ini_get('serialize_precision') === $before ? 'ok' : 'FAIL', 'serialize_precision', 'left unchanged (' . $before . ')');

// ---- Signed examples ----

$dir = $root . '/examples/signed';
$expected = $readJson($dir . '/expected.json');
$files = array_values(array_filter(glob($dir . '/*.json'), fn(string $f): bool => basename($f) !== 'expected.json'));

echo "\nSigned examples: ", count($files), $haveSodium ? '' : ' (sodium functions not available, signatures not checked)', "\n";

$seed = hex2bin($expected->key->seed_hex);
$publicKey = rtrim(strtr(base64_encode(hex2bin($expected->key->public_hex)), '+/', '-_'), '=');
$line($publicKey === $expected->key->public ? 'ok' : 'FAIL', 'expected.json', 'test key encodings agree');

foreach ($files as $file) {
    $name = basename($file);
    $want = $expected->lists->{$name} ?? null;
    if ($want === null) {
        $line('FAIL', $name, 'not listed in expected.json');
        continue;
    }
    $list = $readJson($file);
    $input = ListSignature::signingInput($list);

    if ($want->verifies) {
        $stored = file_get_contents($dir . '/' . $want->signing_input);
        $same = $input === $stored
            && strlen($input) === $want->signing_input_bytes
            && hash('sha256', $input) === $want->signing_input_sha256;
        $line(
            $same ? 'ok' : 'FAIL',
            $name,
            $same
                ? sprintf('signing input matches %s (%d bytes)', $want->signing_input, strlen($input))
                : 'signing input differs from ' . $want->signing_input
        );
        if (($list->signature->key ?? null) !== $expected->key->public) {
            $line('FAIL', $name, 'not signed with the test key');
        }
    }

    if (!$haveSodium) {
        $line('SKIP', $name, $want->verifies ? 'signature must verify' : 'signature must not verify');
        continue;
    }
    $verified = ListSignature::verify($list);
    $line(
        $verified === $want->verifies ? 'ok' : 'FAIL',
        $name,
        $verified ? 'signature verifies' : 'signature does not verify' . ($want->verifies ? '' : ', as expected')
    );
    if ($want->verifies) {
        // Ed25519 signatures are deterministic, so signing again must give the same one.
        $again = ListSignature::sign($list, $seed);
        $line($again->signature == $list->signature ? 'ok' : 'FAIL', $name, 'signing again gives the same signature');
    }
}

foreach (array_keys(get_object_vars($expected->lists)) as $name) {
    if (!is_file($dir . '/' . $name)) {
        $line('FAIL', $name, 'listed in expected.json but the file is missing');
    }
}
if (count($files) === 0) {
    $line('FAIL', 'examples/signed', 'no examples found');
}
if ($skipped > 0 && $requireSodium) {
    $line('FAIL', '--require-sodium', $skipped . ' signature check(s) could not run');
}

echo "\n";
if ($failures > 0) {
    printf("FAIL  %d problem(s)\n", $failures);
    exit(1);
}
printf(
    "PASS  %d canonicalization vectors, %d signed examples%s\n",
    count($vectors),
    count($files),
    $skipped > 0 ? sprintf(', %d signature check(s) SKIPPED: the sodium functions are not available', $skipped) : ', signatures checked'
);
exit(0);
