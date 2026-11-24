<?php
/**
 * Validates every example list against schema/list/v1.json.
 *
 *   examples/valid/*.json     must validate.
 *   examples/invalid/*.json   must fail, and must validate once the repair recorded for
 *                             the file in examples/invalid/expected.json is applied. The
 *                             repair is a JSON Merge Patch (RFC 7396). This proves each
 *                             invalid example fails for its stated reason and no other.
 *
 *   examples/signed/*.json    must validate. Whether their signatures verify is checked
 *                             by tests/signing.php, not here.
 *
 * Exit code 0 when every expectation holds, 1 otherwise.
 *
 * Usage: php tests/validate-examples.php
 */

declare(strict_types=1);

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Dependencies are missing. Run `composer install` first.\n");
    exit(2);
}
require $autoload;

const SCHEMA_ID = 'https://moralcart.com/schema/list/v1.json';

$schemaFile = $root . '/schema/list/v1.json';
$validator = new Validator();
$validator->setMaxErrors(20);
$validator->setStopAtFirstError(false);
$validator->resolver()->registerFile(SCHEMA_ID, $schemaFile);

function readJson(string $file): mixed
{
    return json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
}

/** RFC 7396 JSON Merge Patch on decoded JSON (objects are stdClass). */
function mergePatch(mixed $target, mixed $patch): mixed
{
    if (!$patch instanceof stdClass) {
        return $patch;
    }
    $result = $target instanceof stdClass ? clone $target : new stdClass();
    foreach (get_object_vars($patch) as $key => $value) {
        if ($value === null) {
            unset($result->{$key});
        } else {
            $result->{$key} = mergePatch($result->{$key} ?? null, $value);
        }
    }
    return $result;
}

/** Leaf errors as "<json pointer>: <message>". */
function leafErrors(ValidationError $error): array
{
    $subErrors = $error->subErrors();
    if ($subErrors) {
        return array_merge(...array_map('leafErrors', $subErrors));
    }
    $path = $error->data()->fullPath();
    $pointer = $path ? '/' . implode('/', $path) : '(root)';
    $message = $error->message();
    foreach ($error->args() as $name => $value) {
        $shown = is_array($value) ? implode(', ', array_map('strval', $value)) : (is_scalar($value) ? (string) $value : json_encode($value));
        $message = str_replace(['{' . $name . '}', '{' . $name . ':unique}'], $shown, $message);
    }
    return [$pointer . ': ' . $message];
}

$failures = 0;
$report = function (bool $ok, string $label, string $file, string $detail = '') use (&$failures): void {
    if (!$ok) {
        $failures++;
    }
    printf("  %s  %-44s %s\n", $ok ? 'ok  ' : 'FAIL', $file, $detail === '' ? $label : $label . ': ' . $detail);
};

echo 'Schema: schema/list/v1.json (', SCHEMA_ID, ")\n";

// The schema file must name the id the examples point at.
$schema = readJson($schemaFile);
if (($schema->{'$id'} ?? null) !== SCHEMA_ID) {
    echo "  FAIL  schema \$id is not ", SCHEMA_ID, "\n";
    $failures++;
}

$validFiles = glob($root . '/examples/valid/*.json');
$invalidFiles = array_values(array_filter(
    glob($root . '/examples/invalid/*.json'),
    fn(string $f): bool => basename($f) !== 'expected.json'
));
$signedFiles = array_values(array_filter(
    glob($root . '/examples/signed/*.json'),
    fn(string $f): bool => basename($f) !== 'expected.json'
));
$expected = readJson($root . '/examples/invalid/expected.json');

$mustValidate = function (array $files) use ($validator, $report): void {
    foreach ($files as $file) {
        $result = $validator->validate(readJson($file), SCHEMA_ID);
        $report(
            $result->isValid(),
            $result->isValid() ? 'valid' : 'rejected',
            basename($file),
            $result->isValid() ? '' : implode(' | ', leafErrors($result->error()))
        );
    }
};

echo "\nValid examples (must validate): ", count($validFiles), "\n";
$mustValidate($validFiles);

echo "\nSigned examples (must validate, signatures are checked by tests/signing.php): ", count($signedFiles), "\n";
$mustValidate($signedFiles);

echo "\nInvalid examples (must fail, and must validate once repaired): ", count($invalidFiles), "\n";
foreach ($invalidFiles as $file) {
    $name = basename($file);
    $data = readJson($file);
    $result = $validator->validate($data, SCHEMA_ID);

    if ($result->isValid()) {
        $report(false, 'validated but should have failed', $name);
        continue;
    }
    if (!isset($expected->{$name}->fix, $expected->{$name}->reason)) {
        $report(false, 'no reason and fix recorded in expected.json', $name);
        continue;
    }
    $repaired = $validator->validate(mergePatch($data, $expected->{$name}->fix), SCHEMA_ID);
    if (!$repaired->isValid()) {
        $report(false, 'still invalid after the recorded fix', $name, implode(' | ', leafErrors($repaired->error())));
        continue;
    }
    $report(true, 'rejected', $name, implode(' | ', array_unique(leafErrors($result->error()))));
}

// Every entry in expected.json must have a file.
foreach (array_keys(get_object_vars($expected)) as $name) {
    if (!is_file($root . '/examples/invalid/' . $name)) {
        $report(false, 'listed in expected.json but the file is missing', $name);
    }
}

if (count($validFiles) === 0 || count($invalidFiles) === 0 || count($signedFiles) === 0) {
    echo "\nFAIL  no examples found\n";
    $failures++;
}

echo "\n", $failures === 0
    ? sprintf(
        "PASS  %d valid accepted, %d signed accepted, %d invalid rejected\n",
        count($validFiles),
        count($signedFiles),
        count($invalidFiles)
    )
    : sprintf("FAIL  %d problem(s)\n", $failures);
exit($failures === 0 ? 0 : 1);
