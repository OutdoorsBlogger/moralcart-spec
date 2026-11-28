<?php
/**
 * Shared by the test scripts: reading JSON, the validator, JSON Patch and a small reporter.
 */

declare(strict_types=1);

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

const ROOT = __DIR__ . '/..';
const SCHEMA_ID = 'https://moralcart.com/schema/list/v1.json';
const BUYER_MD_SCHEMA_ID = 'https://raw.githubusercontent.com/OutdoorsBlogger/buyer.md/main/schema/campaign-0.2.schema.json';
// The file as published in buyer.md at tag v0.3 (commit 12d9727).
const BUYER_MD_SCHEMA_SHA256 = '843f1a73652cda33dd97ab3f127737c6690aa4664f33cd497b81f0083738cd78';

if (!is_file(ROOT . '/vendor/autoload.php')) {
    fwrite(STDERR, "Dependencies are missing. Run `composer install` first.\n");
    exit(2);
}
require ROOT . '/vendor/autoload.php';

// Some PHP builds print floats with 100 digits. JSON written by a test must not.
ini_set('serialize_precision', '-1');
// Some PHP builds hide a fatal error and write it to a file. A test must show it.
ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

function readJson(string $file): mixed
{
    return json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
}

/** Every *.json under a folder, as paths relative to the repository root, sorted. */
function jsonFiles(string $folder): array
{
    $found = [];
    $base = realpath(ROOT);
    if (!is_dir(ROOT . '/' . $folder)) {
        return $found;
    }
    $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/' . $folder, FilesystemIterator::SKIP_DOTS));
    foreach ($walker as $file) {
        if ($file->isFile() && $file->getExtension() === 'json') {
            $found[] = substr($file->getRealPath(), strlen($base) + 1);
        }
    }
    sort($found);
    return $found;
}

/** A validator that knows the MoralCart schema, and buyer.md's own schema from its unchanged copy. */
function validators(): array
{
    $ours = new Validator();
    $ours->setMaxErrors(20);
    $ours->setStopAtFirstError(false);
    $ours->resolver()->registerFile(SCHEMA_ID, ROOT . '/schema/list/v1.json');

    $theirs = new Validator();
    $theirs->setMaxErrors(20);
    $theirs->setStopAtFirstError(false);
    $theirs->resolver()->registerFile(BUYER_MD_SCHEMA_ID, ROOT . '/schema/buyer-md/campaign-0.2.schema.json');

    return [$ours, $theirs];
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
        $shown = is_array($value) ? implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)) : (is_scalar($value) ? (string) $value : json_encode($value));
        $message = str_replace(['{' . $name . '}', '{' . $name . ':unique}'], $shown, $message);
    }
    return [$pointer . ': ' . $message];
}

function errorText(ValidationError $error): string
{
    return implode(' | ', array_slice(array_unique(leafErrors($error)), 0, 4));
}

/**
 * Applies a JSON Patch (RFC 6902) to decoded JSON, where objects are stdClass and arrays
 * are lists. Only add, replace and remove are needed here.
 */
function jsonPatch(mixed $document, array $operations): mixed
{
    $document = unserialize(serialize($document)); // a deep copy
    foreach ($operations as $operation) {
        $parts = array_map(
            static fn(string $part): string => str_replace(['~1', '~0'], ['/', '~'], $part),
            array_slice(explode('/', $operation->path), 1)
        );
        $last = array_pop($parts);
        $node = &$document;
        foreach ($parts as $part) {
            if (is_array($node)) {
                $node = &$node[(int) $part];
            } else {
                $node = &$node->{$part};
            }
        }
        $value = property_exists($operation, 'value') ? unserialize(serialize($operation->value)) : null;
        if (is_array($node)) {
            if ($operation->op === 'add') {
                array_splice($node, (int) $last, 0, [$value]);
            } elseif ($operation->op === 'replace') {
                $node[(int) $last] = $value;
            } else {
                array_splice($node, (int) $last, 1);
            }
        } elseif ($operation->op === 'remove') {
            unset($node->{$last});
        } else {
            $node->{$last} = $value;
        }
        unset($node);
    }
    return $document;
}

/** Counts checks and prints one line for each failure. */
final class Report
{
    public int $checks = 0;
    public int $failures = 0;

    public function check(bool $ok, string $what, string $detail = ''): bool
    {
        $this->checks++;
        if (!$ok) {
            $this->failures++;
            echo '  FAIL  ', $what, $detail === '' ? '' : ': ' . $detail, "\n";
        }
        return $ok;
    }

    public function same(mixed $expected, mixed $actual, string $what): bool
    {
        return $this->check(
            $expected == $actual && gettype($expected) === gettype($actual),
            $what,
            'expected ' . json_encode($expected, JSON_UNESCAPED_SLASHES) . ', got ' . json_encode($actual, JSON_UNESCAPED_SLASHES)
        );
    }

    public function finish(string $name): never
    {
        echo $this->failures === 0
            ? sprintf("PASS  %s: %d checks\n", $name, $this->checks)
            : sprintf("FAIL  %s: %d of %d checks failed\n", $name, $this->failures, $this->checks);
        exit($this->failures === 0 ? 0 : 1);
    }
}
