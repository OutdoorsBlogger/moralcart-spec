<?php
/**
 * Checks the signature beside every example list.
 *
 *   Every list under examples/lists/ has a ".sig" beside it, named after the file with
 *   ".sig" added. It must verify with the keys of the publisher whose folder it is in.
 *
 *   The test keys are made from public seeds (conformance/keys.json), and Ed25519 signatures
 *   are the same every time, so the test also signs each file again and expects the very
 *   same document. That catches a list that was edited and not signed again.
 *
 * Usage: php tests/signing.php [--write]
 *   --write   sign every example list again, after an example has changed
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

use MoralCart\Spec\Signature;

$report = new Report();
$publishers = readJson(ROOT . '/conformance/keys.json')->publishers;
$write = in_array('--write', $argv, true);

// The keys file is consistent: each public key is the one its seed gives.
foreach ($publishers as $handle => $publisher) {
    $current = 0;
    foreach ($publisher->keys as $key) {
        $pair = Signature::keypairFromSeed(hex2bin($key->seed_hex));
        $report->same($key->public, $pair['public'], "@$handle key matches its seed");
        $report->check(Signature::decode($key->public, 32) !== null, "@$handle key is 32 bytes in its one spelling");
        $current += $key->status === 'current' ? 1 : 0;
    }
    $report->same(1, $current, "@$handle has one current key");
}

$lists = jsonFiles('examples/lists');
foreach ($lists as $file) {
    $handle = explode('/', $file)[2];
    if (!$report->check(isset($publishers->{$handle}), "$file has a publisher with keys")) {
        continue;
    }
    $bytes = file_get_contents(ROOT . '/' . $file);
    $currentKey = array_values(array_filter($publishers->{$handle}->keys, static fn(stdClass $key): bool => $key->status === 'current'))[0];
    $expected = Signature::sign($bytes, Signature::keypairFromSeed(hex2bin($currentKey->seed_hex))['secret']);
    if ($write) {
        file_put_contents(ROOT . "/$file.sig", $expected);
    }
    if (!$report->check(is_file(ROOT . "/$file.sig"), "$file.sig exists")) {
        continue;
    }
    $sig = file_get_contents(ROOT . "/$file.sig");
    $keys = array_map(static fn(stdClass $key): string => $key->public, $publishers->{$handle}->keys);
    $report->same(Signature::OK, Signature::verify($bytes, $sig, $keys), "$file verifies");
    $report->same($expected, $sig, "$file.sig is the signature of the file as it is now");
    // The file itself carries no signature.
    $report->check(!property_exists(readJson(ROOT . '/' . $file), 'signature'), "$file has no signature member");
}
$report->check(count($lists) >= 10, 'example lists found');

// No stray .sig without its file.
$walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/examples', FilesystemIterator::SKIP_DOTS));
foreach ($walker as $file) {
    if ($file->getExtension() === 'sig') {
        $report->check(is_file(substr($file->getPathname(), 0, -4)), basename($file->getPathname()) . ' sits beside its file');
    }
}

$report->finish(sprintf('signing (%d lists)', count($lists)));
