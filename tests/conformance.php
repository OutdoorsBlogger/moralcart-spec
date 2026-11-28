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

use MoralCart\Spec\Alternatives;
use MoralCart\Spec\Changes;
use MoralCart\Spec\Contradictions;
use MoralCart\Spec\Counts;
use MoralCart\Spec\Library;
use MoralCart\Spec\Matcher;
use MoralCart\Spec\PublishRules;
use MoralCart\Spec\Registry;
use MoralCart\Spec\Resolver;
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
$storedFollows = json_decode(file_get_contents(ROOT . '/conformance/accounts.json'), true)['by_handle'];
$matcher = new Matcher(Registry::load(ROOT . '/conformance/registry'), Library::load(ROOT . '/conformance/library.json', ROOT), $storedFollows);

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

$pathStep = '/^(?:(?:gtin|part number|product id|brand id|brand name|merchant domain) -> mc:(?:brand|product):[a-z0-9-]+'
    . '|product category [0-9]+|brand listed in \\S+ \\S+|category under a targeted category [0-9]+'
    . '|gtin listed on a product target|part number listed on a product target|product id listed on a product target'
    . '|product targeted by its registry id|brand targeted directly|brand targeted by name|brand listed on a parent target'
    . '|domain listed on a parent target|merchant domain listed on a vendor target|category targeted directly'
    . '|reference list of a parent target)$/';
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
    // Every step of every path is one of the fixed phrases listed in docs/check.md.
    foreach ($actual['items'] as $item) {
        foreach ($item['matches'] as $match) {
            foreach ($match['path'] as $step) {
                $report->check(preg_match($pathStep, $step) === 1, "{$case->id} path step is a listed phrase", $step);
            }
        }
    }
    // Every follow of a case is one of the three forms, and names something the fixtures hold.
    $all = Library::load(ROOT . '/conformance/library.json', ROOT);
    foreach ($case->follows as $follow) {
        if (isset($follow->url)) {
            $report->check($all->version($follow->url, $follow->pin ?? $all->versions($follow->url, '9999-12-31')[0]['version'] ?? '') !== null || $all->label($follow->url) !== $follow->url, "{$case->id} follows a list the library holds");
        } elseif (isset($follow->profile)) {
            $report->check($all->listsOf(ltrim($follow->profile, '@'), 'campaign') !== [], "{$case->id} follows a profile that has lists");
        } else {
            $report->check(isset($follow->account, $storedFollows[ltrim($follow->account, '@')]), "{$case->id} follows an account whose stored follows are in accounts.json");
        }
    }
    // A case says so when it holds only for a matcher that has the list file.
    $report->check(in_array($case->applies_to ?? 'both', ['both', 'local'], true), "{$case->id} applies to both kinds of matcher, or says local");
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

// ---- resolve ----
$registry = Registry::load(ROOT . '/conformance/registry');
$library = Library::load(ROOT . '/conformance/library.json', ROOT);
$resolver = new Resolver($registry);
foreach ($cases('resolve.json', 'RSV') as $case) {
    $got = $resolver->resolve($case->query);
    $report->same($sorted($case->expect->brands), $sorted($got['brands']), "{$case->id} brands");
    $report->same($sorted($case->expect->products), $sorted($got['products']), "{$case->id} products");
    $report->same($case->expect->domain, $got['domain'], "{$case->id} domain");
    $report->check(count(get_object_vars($case->query)) === 1, "{$case->id} asks with one identifier");
}

// ---- contradictions ----
$contradictions = new Contradictions($registry, $library);
// An entry is compared whole. Entries and the positions inside one are sets.
$normalEntry = static function (array $entry) use ($sorted): string {
    $positions = $sorted(array_map(static function (array $position): string {
        ksort($position);
        return json_encode($position, JSON_UNESCAPED_SLASHES);
    }, $entry['positions']));
    ksort($entry['about']);
    return json_encode(['about' => $entry['about'], 'positions' => $positions], JSON_UNESCAPED_SLASHES);
};
foreach ($cases('contradictions.json', 'CTR') as $case) {
    $got = $contradictions->find($case->follows, $case->as_of);
    $report->same(
        $sorted(array_map($normalEntry, json_decode(json_encode($case->expect), true))),
        $sorted(array_map($normalEntry, $got)),
        "{$case->id} contradictions"
    );
    $report->check(array_intersect($fieldNames($got), [...$verdictWords, 'winner', 'right', 'wrong']) === [], "{$case->id} no field says which side is right");
}

// ---- changes ----
$changes = new Changes($library);
foreach ($cases('changes.json', 'CHG') as $case) {
    $got = $changes->since($case->follows, $case->since, $case->as_of);
    $want = json_decode(json_encode($case->expect), true);
    if (!$report->same(count($want), count($got), "{$case->id} number of events")) {
        continue;
    }
    // Events come oldest first. Each is compared on the fields the case gives.
    foreach ($want as $i => $event) {
        $report->same($event, array_intersect_key($got[$i], $event), "{$case->id} event $i");
    }
}

// ---- alternatives ----
$alternatives = new Alternatives($registry, $library, $matcher);
$normalRows = static fn(array $rows): array => $sorted(array_map(static function (array $row): string {
    ksort($row);
    return json_encode($row, JSON_UNESCAPED_SLASHES);
}, $rows));
foreach ($cases('alternatives.json', 'ALT') as $case) {
    $got = $alternatives->for($case->item, $case->follows, $case->as_of);
    $want = json_decode(json_encode($case->expect), true);
    $report->same($normalRows($want['named']), $normalRows($got['named']), "{$case->id} named");
    $report->same($normalRows($want['preferred']), $normalRows($got['preferred']), "{$case->id} preferred");
    $report->check(array_intersect($fieldNames($got), [...$verdictWords, 'rank', 'score', 'best']) === [], "{$case->id} nothing is ranked");
}

// ---- counts ----
$counter = new Counts(json_decode(file_get_contents(ROOT . '/conformance/accounts.json'), true), $library);
foreach ($cases('counts.json', 'CNT') as $case) {
    $want = json_decode(json_encode($case->expect), true);
    if (isset($want['followers'])) {
        $got = $counter->followers($case->list);
        $report->same($want['followers'], $got, "{$case->id} followers");
        // A figure below 5 never leaves as a number.
        $report->check(array_filter($got, static fn($figure): bool => is_int($figure) && $figure < 5) === [], "{$case->id} no follower figure below 5 is shown as a number");
    }
    if (isset($want['cosigners'])) {
        $report->same($want['cosigners'], $counter->cosigners($case->list), "{$case->id} co-signers");
    }
}
// Every stored follow names an account that exists, and no account follows silently here.
$stored = json_decode(file_get_contents(ROOT . '/conformance/accounts.json'), true);
$known = array_column($stored['accounts'], 'level', 'id');
foreach ($stored['follows'] as $follow) {
    $report->check(isset($known[$follow['account']]), "account {$follow['account']} exists");
    $report->check(in_array($follow['mode'], ['enforce', 'advise', 'watch'], true) && in_array($follow['visibility'], ['private', 'public'], true), "follow of account {$follow['account']} has a mode and a visibility");
}
foreach ($stored['accounts'] as $account) {
    $report->check(in_array($account['level'], Counts::LEVELS, true), "account {$account['id']} has a known level");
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
