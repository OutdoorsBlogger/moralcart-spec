<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Reference for `changes`: what happened to followed lists since a day.
 *
 * Two kinds of event: a new version, which is also how a list changes its status, and a
 * list reaching its end date. A follow in "watch" mode is included: hearing about changes
 * is what a watch follow is for.
 */
final class Changes
{
    public function __construct(private Library $library)
    {
    }

    /**
     * @param list<stdClass> $follows entries as a buyer.md writes them
     * @param string $since events after this day are returned
     * @param string $asOf the day the question is asked
     * @return list<array<string, mixed>> oldest first
     */
    public function since(array $follows, string $since, string $asOf): array
    {
        $events = [];
        foreach ($follows as $follow) {
            $label = $this->library->label($follow->url);
            $previous = null;
            foreach ($this->library->versions($follow->url, $asOf) as $version) {
                if ($version['published'] > $since) {
                    $event = ['list' => $label, 'type' => 'new_version', 'version' => $version['version'], 'date' => $version['published']];
                    if ($previous !== null) {
                        if ($previous['data']->status !== $version['data']->status) {
                            $event['status'] = ['from' => $previous['data']->status, 'to' => $version['data']->status];
                        }
                        $before = self::targetNames($previous['data']);
                        $after = self::targetNames($version['data']);
                        $event['added'] = array_values(array_diff($after, $before));
                        $event['removed'] = array_values(array_diff($before, $after));
                    }
                    $events[] = $event;
                }
                $previous = $version;
            }
            // The newest version's end date has passed since the day asked about.
            $end = $previous['data']->x_expires ?? null;
            if ($end !== null && $end >= $since && $end < $asOf) {
                $events[] = ['list' => $label, 'type' => 'expired', 'version' => $previous['version'], 'date' => $end];
            }
        }
        usort($events, static fn(array $a, array $b): int => [$a['date'], $a['list'], $a['type']] <=> [$b['date'], $b['list'], $b['type']]);
        return $events;
    }

    /** @return list<string> each target as "type: name" */
    private static function targetNames(stdClass $list): array
    {
        return array_map(static fn(stdClass $target): string => $target->type . ': ' . $target->name, $list->targets ?? []);
    }
}
