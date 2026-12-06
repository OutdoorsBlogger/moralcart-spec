<?php
/**
 * Small checks of the reference code in reference/php/, apart from the fixed test cases.
 *
 * Usage: php tests/reference.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

use MoralCart\Spec\Domain;
use MoralCart\Spec\Gtin;
use MoralCart\Spec\Library;
use MoralCart\Spec\Matcher;
use MoralCart\Spec\NameNormalizer;
use MoralCart\Spec\PublishRules;
use MoralCart\Spec\Registry;

$report = new Report();

// ---- GTINs ----
foreach ([
    '09521001000116' => '09521001000116',   // 14 digits, as written in a list
    '9521001000116' => '09521001000116',    // the same number as 13 digits
    '952100100011' => null,                 // 12 digits that are not that number's UPC form
    '09521001000117' => null,               // wrong check digit
    '0952100100011' => null,                // 13 digits, wrong check digit
    '20000005' => null,                     // 8 digits, wrong check digit
    '0952 1001 000116' => null,             // spaces
    '' => null,
    '9521001000116x' => null,
] as $input => $expected) {
    $report->same($expected, Gtin::normalize((string) $input), "Gtin::normalize('$input')");
}
// Every example GTIN has a valid check digit and the reserved prefix.
foreach (['09521001000116', '09521001000284', '09521002000108', '09521003000190', '09521004000182', '09521005000174', '09521006000166'] as $gtin) {
    $report->check(Gtin::hasValidCheckDigit($gtin), "$gtin has a valid check digit");
}
// A GTIN-8 and a GTIN-12 are padded. The example prefix 952 exists only for 13 digit numbers,
// so these two are in-store numbers (they start with 2), which identify no product anywhere.
$report->same('00000020000004', Gtin::normalize('20000004'), 'a GTIN-8 is padded to 14 digits');
$report->same('00200000000004', Gtin::normalize('200000000004'), 'a GTIN-12 is padded to 14 digits');

// ---- domains ----
foreach ([
    'example-general-store.example' => 'example-general-store.example',
    'www.example-general-store.example' => 'example-general-store.example',
    'WWW.Example-General-Store.EXAMPLE' => 'example-general-store.example',
    'https://shop.example-general-store.example/products/tin-opener?x=1' => 'example-general-store.example',
    'example-general-store.example:8443' => 'example-general-store.example',
    'example-general-store.example.' => 'example-general-store.example',
    'example' => null,
    'not a domain' => null,
    '' => null,
] as $input => $expected) {
    $report->same($expected, Domain::registrable((string) $input), "Domain::registrable('$input')");
}
$report->check(Domain::isRegistrable('example-general-store.example'), 'a registrable domain is written as one');
$report->check(!Domain::isRegistrable('shop.example-general-store.example'), 'a host under a domain is not');

// ---- names ----
foreach ([
    'Example Tuna' => 'example tuna',
    '  EXAMPLE TUNA  ' => 'example tuna',
    'Example Tuna™' => 'example tuna',
    'Example Tuna & Example Hot Sauce' => 'example tuna and example hot sauce',
    "Example Apparel's" => 'example apparels',
    'Example-Tuna' => 'example tuna',
    'Éxample Tuna' => 'example tuna',
    'Ｅｘａｍｐｌｅ' => 'example',
    'E.X.A.M.P.L.E.' => 'example',
    'Example Bay Cannery Workers\' Union' => 'example bay cannery workers union',
    '!!!' => '',
] as $input => $expected) {
    $report->same($expected, NameNormalizer::normalize((string) $input), "NameNormalizer::normalize('$input')");
}
$report->same('example tuna', NameNormalizer::normalize(NameNormalizer::normalize('Example-Tuna')), 'normalizing twice changes nothing');
$report->same(1, NameNormalizer::VERSION, 'the normalizer version');

// ---- the 12 month limit ----
foreach ([
    '2026-11-25' => '2027-11-25',
    '2027-02-28' => '2028-02-28',
    '2028-02-29' => '2029-02-28',
    '2026-12-31' => '2027-12-31',
] as $day => $limit) {
    $report->same($limit, PublishRules::twelveMonthsAfter((string) $day), "the last end date for a version published on $day");
}
$report->check(PublishRules::isDay('2028-02-29') && !PublishRules::isDay('2027-02-29') && !PublishRules::isDay('2027-13-01'), 'only real calendar days pass');

// ---- a category target covers the categories under it ----
// No example list targets a category above a product's own, so this is built here.
$registry = Registry::load(ROOT . '/conformance/registry');
$report->same(['5813', '4629', '432', '422', '412'], $registry->categoriesOf('example-tuna-chunk-light'), 'the categories above canned seafood');
$folder = sys_get_temp_dir() . '/moralcart-spec-test-' . bin2hex(random_bytes(6));
mkdir($folder);
$list = readJson(ROOT . '/examples/lists/example-newcomer/my-first-list/2026-11-25.1.json');
$list->targets = [(object) [
    'type' => 'category',
    'name' => 'Food',
    'identifiers' => (object) ['taxonomy' => [(object) ['name' => 'google', 'id' => '422']]],
    'action' => 'avoid',
    'expires' => '2027-02-25',
]];
file_put_contents("$folder/list.json", json_encode($list));
file_put_contents("$folder/library.json", json_encode(['lists' => [[
    'url' => 'https://moralcart.com/@example-newcomer/my-first-list.json',
    'list' => '@example-newcomer/my-first-list',
    'versions' => [['version' => '2026-11-25.1', 'published' => '2026-11-25', 'file' => 'list.json']],
]]]));
$matcher = new Matcher($registry, Library::load("$folder/library.json", $folder));
$follows = [(object) ['url' => 'https://moralcart.com/@example-newcomer/my-first-list.json', 'pin' => '2026-11-25.1', 'mode' => 'enforce']];
$result = $matcher->check([(object) ['gtin' => '09521001000116'], (object) ['gtin' => '09521004000182']], $follows, '2026-11-27');
$report->same(
    ['gtin -> mc:product:example-tuna-chunk-light', 'product category 5813', 'category under a targeted category 422'],
    $result['items'][0]['matches'][0]['path'] ?? null,
    'a product matches a category target two levels above its own category'
);
$report->same([], $result['items'][1]['matches'], 'a product in another branch of the tree does not');
unlink("$folder/list.json");
unlink("$folder/library.json");
rmdir($folder);

$report->finish('reference');
