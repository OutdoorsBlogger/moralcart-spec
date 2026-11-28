<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Figures a host computes from a list file and serves beside it, never inside it.
 * Only the ones that follow from the file alone are here.
 */
final class Signals
{
    /**
     * evidence_link_pct: the percent of targets that carry a source link of their own,
     * as a whole number, halves rounded up. Null for a list with no targets.
     *
     * It counts links. It says nothing about what they prove.
     */
    public static function evidenceLinkPct(stdClass $campaign): ?int
    {
        $targets = $campaign->targets ?? [];
        if ($targets === []) {
            return null;
        }
        $withLink = count(array_filter($targets, static fn(stdClass $target): bool => ($target->evidence ?? []) !== []));
        return intdiv($withLink * 200 + count($targets), count($targets) * 2);
    }

    /** Whether the list as a whole carries a source link. */
    public static function listHasEvidenceLink(stdClass $campaign): bool
    {
        return ($campaign->x_evidence ?? []) !== [];
    }
}
