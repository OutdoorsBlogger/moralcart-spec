<?php
/**
 * Runs the fixed test cases in conformance/ against the reference code in reference/php/.
 *
 * This proves that the cases agree with each other and with the reference. It does not
 * test a service: a service runs the same cases against itself (conformance/README.md).
 *
 * Usage: php tests/conformance.php [--fixed] [--show CASE-ID]
 *   --fixed   run only the cases marked "fixed"
 *   --show    print what the reference returns for one check case
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

use MoralCart\Spec\Library;
use MoralCart\Spec\Matcher;
use MoralCart\Spec\PublishRules;
use MoralCart\Spec\Registry;
use MoralCart\Spec\Signals;
use MoralCart\Spec\Signature;

$onlyFixed = in_array('--fixed', $argv, true);
$show = ($at = array_search('--show', $argv, true)) !== false ? ($argv[$at + 1] ?? null) : null;

$report = new Report();
[$ours] = validators();
$seen = [];
$counts = ['fixed' => 0, 'proposed' => 0];

/** Cases of one file, with the checks every case has to pass. */
$cases = function (string $file, string $prefix) use ($report, $onlyFixed, &$seen, &$counts): array {
    $run = [];
    foreach (readJson(ROOT . "/conformance/$file")->cases as $case) {
        $report->check(preg_match('/^' . $prefix . '-[0-9]{3}$/', $case->id ?? '') === 1, "$file: case ID " . ($case->id ?? '(none)') . " has the form $prefix-000");
        $report->check(!isset($seen[$case->id]), "{$case->id} is used once");
        $seen[$case->id] = true;
        $report->check(in_array($case->status ?? null, ['fixed', 'proposed'], true), "{$case->id} is fixed or proposed");
        $report->check(isset($case->title), "{$case->id} has a title");
        // A proposed case says what it rests on, and its number says so too.
        $report->check(($case->status === 'proposed') === isset($case->basis), "{$case->id} has a basis exactly when it is proposed");
        $report->check(($case->status === 'proposed') === ((int) substr($case->id, -3) >= 100), "{$case->id} is numbered from 100 exactly when it is proposed");
        if ($onlyFixed && $case->status !== 'fixed') {
            continue;
        }
        $counts[$case->status]++;
        $run[] = $case;
    }
    return $run;
};

// ---- check and check_cart ----
$matcher = new Matcher(Registry::load(ROOT . '/conformance/registry'), Library::load(ROOT . '/conformance/library.json', ROOT));

/** A match as the cases compare it: every field, with a missing mark read as false. */
$normalMatch = static function (array $match): string {
    foreach (['newer_than_pin', 'newer_than_file', 'review_passed'] as $mark) {
        $match[$mark] = $match[$mark] ?? false;
    }
    ksort($match);
    return json_encode($match, JSON_UNESCAPED_SLASHES);
};
$sorted = static function (array $values): array {
    sort($values);
    return $values;
};
// Words that would make a result read as a verdict. None may appear as a field name.
$verdictWords = ['allow', 'allowed', 'deny', 'denied', 'verdict', 'decision', 'pass', 'fail', 'ok', 'approved', 'rejected', 'blocked', 'buy'];
$fieldNames = static function (mixed $value) use (&$fieldNames): array {
    $names = [];
    if (is_array($value)) {
        foreach ($value as $key => $child) {
            if (is_string($key)) {
                $names[] = $key;
            }
            array_push($names, ...$fieldNames($child));
        }
    }
    return $names;
};

foreach ($cases('check.json', 'CHK') as $case) {
    $actual = $matcher->check($case->items, $case->follows, $case->as_of);
    if ($show === $case->id) {
        echo json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    }
    $expected = json_decode(json_encode($case->expect), true);

    foreach ($expected['items'] ?? [] as $i => $item) {
        $got = $actual['items'][$i] ?? null;
        if (!$report->check($got !== null, "{$case->id} item $i exists")) {
            continue;
        }
        $report->same($item['ref'] ?? null, $got['ref'] ?? null, "{$case->id} item $i ref is returned untouched");
        $report->same($sorted($item['resolved']['brands']), $sorted($got['resolved']['brands']), "{$case->id} item $i resolved brands");
        $report->same($sorted($item['resolved']['products']), $sorted($got['resolved']['products']), "{$case->id} item $i resolved products");
        // Matches are a set: their order carries no meaning.
        $report->same(
            $sorted(array_map($normalMatch, $item['matches'])),
            $sorted(array_map($normalMatch, $got['matches'])),
            "{$case->id} item $i matches"
        );
    }
    if (isset($expected['items'])) {
        $report->same(count($expected['items']), count($actual['items']), "{$case->id} number of items");
    }
    if (isset($expected['summary'])) {
        $want = $expected['summary'];
        $have = $actual['summary'];
        foreach (['items', 'unresolved', 'matched'] as $count) {
            $report->same($want[$count], $have[$count], "{$case->id} summary $count");
        }
        ksort($want['by_action']);
        ksort($have['by_action']);
        $report->same($want['by_action'], $have['by_action'], "{$case->id} summary by_action");
        $report->same(
            $sorted(array_map('json_encode', $want['by_list'])),
            $sorted(array_map('json_encode', $have['by_list'])),
            "{$case->id} summary by_list"
        );
    }
    $report->check(array_intersect($fieldNames($actual), $verdictWords) === [], "{$case->id} no field reads as a verdict");
    // Every list a case follows is in the library.
    foreach ($case->follows as $follow) {
        $report->check(Library::load(ROOT . '/conformance/library.json', ROOT)->newest($follow->url, '9999-12-31') !== null, "{$case->id} follows a list the library holds");
    }
}

// ---- publish ----
foreach ($cases('publish.json', 'PUB') as $case) {
    $list = readJson(ROOT . '/' . $case->list);
    if (isset($case->patch)) {
        $list = jsonPatch($list, $case->patch);
    }
    // The schema first. A list that fails it goes no further.
    $refusedBy = $ours->validate($list, SCHEMA_ID)->isValid()
        ? array_values(array_unique(array_column(PublishRules::check($list, $case->published), 'rule')))
        : ['schema'];
    sort($refusedBy);

    if (isset($case->expect->accepted)) {
        $report->same([], $refusedBy, "{$case->id} is accepted");
        continue;
    }
    $want = $case->expect->refused;
    sort($want);
    if (($case->expect->match ?? 'all') === 'any') {
        $report->check(count($refusedBy) === 1 && in_array($refusedBy[0], $want, true), "{$case->id} is refused by one of " . implode(', ', $want), 'got ' . implode(', ', $refusedBy));
    } else {
        $report->same($want, $refusedBy, "{$case->id} is refused by");
    }
}

// ---- signing ----
$keys = readJson(ROOT . '/conformance/keys.json')->publishers;
$publicKeys = static fn(string $handle): array => array_map(static fn(stdClass $key): string => $key->public, $keys->{$handle}->keys);
foreach ($cases('signing.json', 'SIG') as $case) {
    $report->same(
        $case->expect,
        Signature::verify(file_get_contents(ROOT . '/' . $case->file), file_get_contents(ROOT . '/' . $case->sig), $publicKeys($case->publisher)),
        "{$case->id} " . $case->title
    );
}

// ---- computed figures ----
foreach ($cases('signals.json', 'SGN') as $case) {
    $list = readJson(ROOT . '/' . $case->list);
    $report->same($case->expect->evidence_link_pct, Signals::evidenceLinkPct($list), "{$case->id} evidence_link_pct");
    $report->same($case->expect->list_has_link, Signals::listHasEvidenceLink($list), "{$case->id} list_has_link");
}

// ---- the fixtures themselves ----
// Every file the library names exists and says the version the library says.
foreach (readJson(ROOT . '/conformance/library.json')->lists as $entry) {
    foreach ($entry->versions as $version) {
        $file = ROOT . '/' . $version->file;
        if ($report->check(is_file($file), "{$version->file} exists")) {
            $report->same($version->version, readJson($file)->version, "{$version->file} is version {$version->version}");
        }
    }
}
// The registry snapshot of the cast holds only reserved example identifiers.
foreach (file(ROOT . '/conformance/registry/product_identifiers.ndjson', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $row = json_decode($line);
    if ($row->type === 'gtin') {
        $report->check(str_starts_with($row->value, '0952') && \MoralCart\Spec\Gtin::hasValidCheckDigit($row->value), "GTIN {$row->value} is a valid example GTIN (prefix 952)");
    }
}
foreach (file(ROOT . '/conformance/registry/brand_identifiers.ndjson', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $row = json_decode($line);
    if ($row->type === 'domain') {
        $report->check(str_ends_with($row->value, '.example'), "domain {$row->value} ends in .example");
    }
}

$report->finish(sprintf('conformance (%d fixed and %d proposed cases)', $counts['fixed'], $counts['proposed']));
