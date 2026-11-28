<?php
/**
 * Checks the schema and every example list.
 *
 *   schema/buyer-md/                 is buyer.md's campaign schema 0.2, unchanged, and the copy
 *                                    inside schema/list/v1.json is the same schema.
 *   examples/lists/**.json           validate against schema/list/v1.json. Campaign lists also
 *                                    validate against buyer.md's own schema.
 *   examples/elsewhere/**.json       campaign files hosted on a publisher's own site. They
 *                                    validate against buyer.md's schema. They need not meet
 *                                    MoralCart's publish rules, and these do not.
 *   examples/invalid/*.json          fail schema/list/v1.json, and validate once the repair in
 *                                    expected.json (a JSON Patch, RFC 6902) is applied. That
 *                                    proves each one fails for its stated reason and no other.
 *                                    expected.json also says whether the file is still a valid
 *                                    buyer.md campaign file, which shows whose rule it breaks.
 *
 * Usage: php tests/schema.php
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$report = new Report();
[$ours, $theirs] = validators();

// 1. buyer.md's schema is taken in unchanged.
$copy = ROOT . '/schema/buyer-md/campaign-0.2.schema.json';
$report->same(BUYER_MD_SCHEMA_SHA256, hash_file('sha256', $copy), 'schema/buyer-md/campaign-0.2.schema.json is the file buyer.md published');
$schema = readJson(ROOT . '/schema/list/v1.json');
$report->same(SCHEMA_ID, $schema->{'$id'} ?? null, 'schema $id');
$report->check($schema->{'$defs'}->buyerMdCampaign02 == readJson($copy), 'the copy of buyer.md\'s schema inside v1.json equals schema/buyer-md/campaign-0.2.schema.json');
$report->same(BUYER_MD_SCHEMA_ID, $schema->{'$defs'}->buyerMdCampaign02->{'$id'} ?? null, 'the embedded copy keeps its own $id');

// 2. Lists published on MoralCart.
$lists = jsonFiles('examples/lists');
$report->check(count($lists) >= 10, 'example lists found', (string) count($lists));
$campaigns = 0;
$references = 0;
foreach ($lists as $file) {
    $data = readJson(ROOT . '/' . $file);
    $result = $ours->validate($data, SCHEMA_ID);
    $report->check($result->isValid(), "$file validates", $result->isValid() ? '' : errorText($result->error()));
    if (isset($data->campaign_version)) {
        $campaigns++;
        $result = $theirs->validate($data, BUYER_MD_SCHEMA_ID);
        $report->check($result->isValid(), "$file is a valid buyer.md campaign file", $result->isValid() ? '' : errorText($result->error()));
        // The folder is the handle, the slug and the version, as the list's address is.
        $report->same(basename($file, '.json'), $data->version, "$file is named after its version");
    } else {
        $references++;
        $report->same('reference', $data->type ?? null, "$file is a reference list");
        $report->same(basename($file, '.json'), $data->version, "$file is named after its version");
    }
}
$report->check($campaigns > 0 && $references > 0, 'both kinds of list are among the examples');

// 3. Campaign files hosted elsewhere.
$elsewhere = jsonFiles('examples/elsewhere');
$report->check(count($elsewhere) >= 1, 'a self-hosted example exists');
foreach ($elsewhere as $file) {
    $data = readJson(ROOT . '/' . $file);
    $result = $theirs->validate($data, BUYER_MD_SCHEMA_ID);
    $report->check($result->isValid(), "$file is a valid buyer.md campaign file", $result->isValid() ? '' : errorText($result->error()));
    $report->check(!$ours->validate($data, SCHEMA_ID)->isValid(), "$file does not meet MoralCart's publish rules, and does not have to");
}

// 4. Invalid examples.
$expected = readJson(ROOT . '/examples/invalid/expected.json');
$invalid = array_values(array_filter(jsonFiles('examples/invalid'), static fn(string $f): bool => basename($f) !== 'expected.json'));
$report->check(count($invalid) >= 40, 'invalid examples found', (string) count($invalid));
foreach ($invalid as $file) {
    $name = basename($file);
    $data = readJson(ROOT . '/' . $file);
    if (!$report->check(isset($expected->{$name}->reason, $expected->{$name}->fix), "$name has a reason and a fix in expected.json")) {
        continue;
    }
    $report->check(!$ours->validate($data, SCHEMA_ID)->isValid(), "$name is rejected");
    $repaired = $ours->validate(jsonPatch($data, $expected->{$name}->fix), SCHEMA_ID);
    $report->check($repaired->isValid(), "$name validates once repaired", $repaired->isValid() ? '' : errorText($repaired->error()));
    if (isset($data->campaign_version)) {
        if ($report->check(isset($expected->{$name}->valid_buyer_md), "$name says whether it is still a valid buyer.md file")) {
            $report->same($expected->{$name}->valid_buyer_md, $theirs->validate($data, BUYER_MD_SCHEMA_ID)->isValid(), "$name as a buyer.md campaign file");
        }
    }
}
foreach (array_keys(get_object_vars($expected)) as $name) {
    $report->check(is_file(ROOT . '/examples/invalid/' . $name), "$name is listed in expected.json and exists");
}

// 5. The rules this project may never lose, each proven by a named example.
foreach ([
    'target-person.json' => 'there is no target type for a person',
    'campaign-missing-x-expires.json' => 'a campaign list has an end date',
    'reference-missing-expires.json' => 'a reference list has an end date',
    'campaign-missing-x-compensation.json' => 'a campaign list discloses compensation',
    'reference-missing-compensation.json' => 'a reference list discloses compensation',
    'campaign-computed-field.json' => 'a computed figure is not written into a list file',
    'campaign-with-offers.json' => 'offers are refused',
    'campaign-with-affiliate.json' => 'an affiliate block is refused',
] as $name => $rule) {
    $report->check(in_array("examples/invalid/$name", $invalid, true), "an example proves that $rule");
}

$report->finish(sprintf('schema (%d campaign lists, %d reference lists, %d elsewhere, %d invalid)', $campaigns, $references, count($elsewhere), count($invalid)));
