<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use DateTimeImmutable;
use stdClass;

/**
 * The rules MoralCart checks at publish that a JSON Schema cannot express.
 * docs/campaign-lists.md lists them with the same names.
 *
 * Run this on a list that has already passed schema/list/v1.json. It reports every rule
 * the list breaks, each with the place in the file.
 *
 * Not checked here, because they need the service: that a registry ID or a category ID
 * exists, that a referenced list exists at the version named, that the publisher's
 * address is the publisher's, and the content rules that people apply.
 */
final class PublishRules
{
    /** A campaign file larger than this is refused. buyer.md lets agents refuse one over 1 MB. */
    public const MAX_BYTES = 1_000_000;

    /**
     * @param stdClass $list the decoded list, objects as stdClass
     * @param string $publishDay the day the version is published, YYYY-MM-DD (UTC)
     * @return list<array{rule: string, at: string}> empty when the list may be published
     */
    public static function check(stdClass $list, string $publishDay): array
    {
        $found = [];
        $add = static function (string $rule, string $at) use (&$found): void {
            $found[] = ['rule' => $rule, 'at' => $at];
        };

        $campaign = isset($list->campaign_version);
        $end = $campaign ? ($list->x_expires ?? null) : ($list->dates->expires ?? null);
        $endAt = $campaign ? '/x_expires' : '/dates/expires';

        // Every date in the file is a real calendar day.
        foreach (self::dates($list, $campaign) as $at => $day) {
            if (!self::isDay($day)) {
                $add('date-invalid', $at);
            }
        }
        if (!self::isDay($publishDay) || !is_string($end) || !self::isDay($end)) {
            return $found;
        }

        // The end date: after the publish day, and at most 12 months after it.
        if ($end <= $publishDay) {
            $add('expires-past', $endAt);
        }
        if ($end > self::twelveMonthsAfter($publishDay)) {
            $add('expires-max', $endAt);
        }

        // The version is named for the day it is published.
        if (is_string($list->version ?? null) && substr($list->version, 0, 10) !== $publishDay) {
            $add('version-day', '/version');
        }

        if (!$campaign) {
            if (isset($list->dates->review_by) && self::isDay($list->dates->review_by) && $list->dates->review_by > $end) {
                $add('review-by-order', '/dates/review_by');
            }
            return $found;
        }

        if (($list->updated ?? null) !== $publishDay) {
            $add('updated-day', '/updated');
        }
        if (is_string($list->review_by ?? null) && self::isDay($list->review_by) && $list->review_by > $end) {
            $add('review-by-order', '/review_by');
        }

        $refs = [];
        foreach ($list->x_refs ?? [] as $ref) {
            $refs[$ref->list . ' ' . $ref->version] = true;
        }

        foreach ($list->targets ?? [] as $i => $target) {
            if (is_string($target->expires ?? null) && self::isDay($target->expires) && $target->expires > $end) {
                $add('target-expires-order', "/targets/$i/expires");
            }
            foreach ($target->identifiers->gtins ?? [] as $j => $gtin) {
                if (!Gtin::hasValidCheckDigit($gtin)) {
                    $add('gtin-check-digit', "/targets/$i/identifiers/gtins/$j");
                }
            }
            foreach ($target->identifiers->domains ?? [] as $j => $domain) {
                if (!Domain::isRegistrable($domain)) {
                    $add('domain-not-registrable', "/targets/$i/identifiers/domains/$j");
                }
            }
            if (isset($target->x_source) && !isset($refs[$target->x_source->list . ' ' . $target->x_source->version])) {
                $add('source-not-in-refs', "/targets/$i/x_source");
            }
        }
        return $found;
    }

    /** The last day an end date may fall on for a version published on $day. */
    public static function twelveMonthsAfter(string $day): string
    {
        [$year, $month, $date] = array_map('intval', explode('-', $day));
        // The same day one year on. For 29 February that day does not exist, so 28 February.
        if ($month === 2 && $date === 29) {
            $date = 28;
        }
        return sprintf('%04d-%02d-%02d', $year + 1, $month, $date);
    }

    public static function isDay(string $value): bool
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $day !== false && $day->format('Y-m-d') === $value;
    }

    /** @return array<string, string> JSON pointer => value, for every date member that is a string */
    private static function dates(stdClass $list, bool $campaign): array
    {
        $dates = [];
        $take = static function (string $at, mixed $value) use (&$dates): void {
            if (is_string($value)) {
                $dates[$at] = $value;
            }
        };
        if ($campaign) {
            foreach (['updated', 'review_by', 'x_expires'] as $name) {
                $take("/$name", $list->{$name} ?? null);
            }
            foreach ($list->x_evidence ?? [] as $i => $entry) {
                $take("/x_evidence/$i/date", $entry->date ?? null);
            }
            foreach ($list->targets ?? [] as $i => $target) {
                $take("/targets/$i/expires", $target->expires ?? null);
                foreach ($target->evidence ?? [] as $j => $entry) {
                    $take("/targets/$i/evidence/$j/date", $entry->date ?? null);
                }
            }
        } else {
            foreach (['created', 'review_by', 'expires'] as $name) {
                $take("/dates/$name", $list->dates->{$name} ?? null);
            }
            foreach ($list->evidence ?? [] as $i => $entry) {
                $take("/evidence/$i/date", $entry->date ?? null);
            }
        }
        return $dates;
    }
}
