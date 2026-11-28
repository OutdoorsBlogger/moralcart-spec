<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Reference matching of items against followed lists. docs/check.md has the rules.
 *
 * It returns every target that matches an item as a match of its own, with the path that
 * led to it. It never picks one, ranks them or says whether to buy: that is the buyer's
 * agent's decision.
 *
 * Matching here is exact: a domain, a GTIN, a part number, a product ID, a brand name
 * after normalization. It scores no near match and judges no title.
 *
 * This is a local matcher: it holds every list file it is asked about, wherever the list
 * is hosted. It is a reference for the fixed test cases in conformance/, written to be
 * read. It is not the service's code.
 *
 * Every step of a path is one of the fixed phrases listed in docs/check.md. A step may
 * carry a registry ID, a category ID or a list with its version. It never repeats words a
 * publisher wrote, such as a target's name: a match says which target it means by the
 * target's place in the file.
 */
final class Matcher
{
    /**
     * @param array<string, list<array<string, mixed>>> $storedFollows the stored follows of
     *     accounts, by handle, for a follow written as { account: "@handle" }
     */
    public function __construct(private Registry $registry, private Library $library, private array $storedFollows = [])
    {
    }

    /**
     * @param list<stdClass> $items
     * @param list<stdClass> $follows a list as a buyer.md writes it, { url, pin, mode }, or
     *     one of two forms of the service's own: { profile: "@handle" } and { account: "@handle" }
     * @param string $asOf the day the check runs, YYYY-MM-DD
     * @return array{items: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function check(array $items, array $follows, string $asOf): array
    {
        $follows = $this->expand($follows);
        $results = [];
        foreach ($items as $item) {
            $facts = $this->resolve($item);
            $matches = [];
            foreach ($follows as $follow) {
                array_push($matches, ...$this->matchFollow($follow, $facts, $asOf));
            }
            $result = [];
            if (isset($item->ref)) {
                $result['ref'] = $item->ref;
            }
            $result['resolved'] = [
                'brands' => array_map(static fn(string $slug): string => "mc:brand:$slug", array_keys($facts['brands'])),
                'products' => array_map(static fn(string $slug): string => "mc:product:$slug", array_keys($facts['products'])),
            ];
            $result['matches'] = $matches;
            $results[] = $result;
        }
        return ['items' => $results, 'summary' => self::summary($results)];
    }

    /**
     * Turns the service's own two forms of follow into plain list entries.
     *
     * @param list<stdClass> $follows
     * @return list<stdClass> each with url, and mode and pin where known
     */
    private function expand(array $follows): array
    {
        $entries = [];
        foreach ($follows as $follow) {
            if (isset($follow->profile)) {
                // A follow of a profile stands for a follow of each of its campaign lists.
                foreach ($this->library->listsOf(ltrim($follow->profile, '@'), 'campaign') as $url) {
                    $entries[] = (object) ['url' => $url, 'mode' => $follow->mode ?? 'advise'];
                }
            } elseif (isset($follow->account)) {
                // An account's handle stands for its public follows. Private ones are left
                // out: they are used only when the request is made as that account.
                foreach ($this->storedFollows[ltrim($follow->account, '@')] ?? [] as $stored) {
                    if ($stored['visibility'] !== 'public') {
                        continue;
                    }
                    $entry = ['url' => $stored['target'], 'mode' => $stored['mode']];
                    // A follow of the newest version has no pin. The version recorded when
                    // the follow was made stands in for one, so that an addition can be told.
                    $pin = $stored['pin'] ?? $stored['version_at_follow'] ?? null;
                    $entries[] = (object) ($pin === null ? $entry : $entry + ['pin' => $pin]);
                }
            } else {
                $entries[] = $follow;
            }
        }
        return $entries;
    }

    /**
     * What the identifiers on an item lead to.
     *
     * @return array{domain: ?string, gtin: ?string, ids: list<string>, mpn: ?string, brandText: ?string, named: list<string>,
     *     brands: array<string, string>, products: array<string, string>, categories: array<string, array{string, string, int}>}
     *     brands and products map a slug to the identifier that led to it
     */
    private function resolve(stdClass $item): array
    {
        $facts = [
            'domain' => isset($item->merchant) ? Domain::registrable($item->merchant) : null,
            'gtin' => isset($item->gtin) ? Gtin::normalize($item->gtin) : null,
            'ids' => [],
            'mpn' => isset($item->mpn) ? mb_strtolower($item->mpn, 'UTF-8') : null,
            'brandText' => null,
            'named' => [],
            'brands' => [],
            'products' => [],
            'categories' => [],
        ];

        // GTIN to a product entry.
        if ($facts['gtin'] !== null) {
            foreach ($this->registry->productsByGtin($facts['gtin']) as $product) {
                $facts['products'][$product] ??= 'gtin';
            }
        }

        // Product IDs: ours, or an outside catalog's.
        foreach ($item->ids ?? [] as $id) {
            $facts['ids'][] = $id->authority . ' ' . $id->id;
            if ($id->authority === 'moralcart.com') {
                if (str_starts_with($id->id, 'mc:product:') && $this->registry->hasProduct(substr($id->id, 11))) {
                    $facts['products'][substr($id->id, 11)] ??= 'product id';
                } elseif (str_starts_with($id->id, 'mc:brand:') && $this->registry->hasBrand(substr($id->id, 9))) {
                    $facts['brands'][substr($id->id, 9)] ??= 'brand id';
                }
                continue;
            }
            foreach ($this->registry->productsByOutsideId($id->authority, $id->id) as $product) {
                $facts['products'][$product] ??= 'product id';
            }
        }

        // The brand as text, compared after normalization. Exact names only.
        $named = [];
        if (isset($item->brand) && NameNormalizer::normalize($item->brand) !== '') {
            $facts['brandText'] = NameNormalizer::normalize($item->brand);
            $named = $this->registry->brandsNamed($item->brand);
            $facts['named'] = $named;
        }

        // A part number, within the brands the item names.
        if (isset($item->mpn) && $named !== []) {
            foreach ($this->registry->productsByPartNumber($item->mpn, $named) as $product) {
                $facts['products'][$product] ??= 'part number';
            }
        }

        // Product entry to brand and to category.
        foreach ($facts['products'] as $product => $route) {
            $facts['brands'][$this->registry->brandOf($product)] ??= $route;
            foreach ($this->registry->categoriesOf($product) as $depth => $category) {
                $facts['categories'][$category] ??= [$route, $product, $depth];
            }
        }
        foreach ($named as $brand) {
            $facts['brands'][$brand] ??= 'brand name';
        }

        // The store is a brand's own site. A last step only: a brand's shop may sell other
        // makers' goods, so a brand or a product code on the item wins over the domain.
        if ($facts['brands'] === [] && $facts['domain'] !== null) {
            foreach ($this->registry->brandsAtDomain($facts['domain']) as $brand) {
                $facts['brands'][$brand] = 'merchant domain';
            }
        }
        return $facts;
    }

    /** @return list<array<string, mixed>> */
    private function matchFollow(stdClass $follow, array $facts, string $asOf): array
    {
        // A "watch" follow tells its owner about changes. No agent uses the list.
        if (($follow->mode ?? 'advise') === 'watch') {
            return [];
        }
        // The newest version still served. A withdrawn version is not.
        $current = $this->library->newest($follow->url, $asOf);
        if ($current === null) {
            return [];
        }
        $list = $current['data'];

        // After its end date a list stops matching.
        if (isset($list->x_expires) && $asOf > $list->x_expires) {
            return [];
        }

        // What the pinned version would have matched, to tell additions from the rest.
        $pinned = null;
        if (isset($follow->pin) && $follow->pin !== $current['version']) {
            $pinnedVersion = $this->library->version($follow->url, $follow->pin);
            if ($pinnedVersion !== null) {
                $pinned = [];
                foreach ($pinnedVersion['data']->targets as $target) {
                    if ($this->matchTarget($target, $facts, $asOf) !== null) {
                        $pinned[self::targetKey($target)] = true;
                    }
                }
            }
        }

        $matches = [];
        foreach ($list->targets as $index => $target) {
            if (isset($target->expires) && $asOf > $target->expires) {
                continue;
            }
            // A target's own status wins over the list's. Resolved and lifted are not matched.
            $status = $target->status ?? $list->status ?? 'active';
            if ($status === 'resolved' || $status === 'lifted') {
                continue;
            }
            $found = $this->matchTarget($target, $facts, $asOf);
            if ($found === null) {
                continue;
            }
            $match = [
                'list' => $this->library->label($follow->url),
                'version' => $current['version'],
                'target' => $index,
                'action' => $target->action,
            ];
            if (isset($target->weight)) {
                $match['weight'] = $target->weight;
            }
            $match['path'] = $found['path'];
            if (isset($list->x_compensation)) {
                $match['compensation'] = self::compensation($list->x_compensation);
            }
            if ($status === 'negotiating') {
                $match['status'] = 'negotiating';
            }
            if ($pinned !== null && !isset($pinned[self::targetKey($target)])) {
                $match['newer_than_pin'] = true;
            }
            if ($found['newerThanFile']) {
                $match['newer_than_file'] = true;
            }
            if (isset($list->review_by) && $asOf > $list->review_by) {
                $match['review_passed'] = true;
            }
            $matches[] = $match;
        }
        return $matches;
    }

    /**
     * Whether one target matches the item, tried in the matching order.
     *
     * @return ?array{path: list<string>, newerThanFile: bool}
     */
    private function matchTarget(stdClass $target, array $facts, string $asOf): ?array
    {
        $ids = $target->identifiers ?? new stdClass();
        $path = match ($target->type) {
            'vendor' => $this->vendor($ids, $facts),
            'product' => $this->product($ids, $facts),
            'brand' => $this->brand($target, $ids, $facts),
            'category' => $this->category($ids, $facts),
            'parent' => null,
            default => null, // a type this code does not know is skipped, as buyer.md asks
        };
        if ($path !== null) {
            return ['path' => $path, 'newerThanFile' => false];
        }
        return $target->type === 'parent' ? $this->parent($target, $ids, $facts, $asOf) : null;
    }

    /** Step 1: the store's domain against vendor targets. */
    private function vendor(stdClass $ids, array $facts): ?array
    {
        return self::listsDomain($ids, $facts) ? ['merchant domain listed on a vendor target'] : null;
    }

    /** Step 2: a GTIN, a part number or a product ID against product targets. */
    private function product(stdClass $ids, array $facts): ?array
    {
        if ($facts['gtin'] !== null) {
            foreach ($ids->gtins ?? [] as $gtin) {
                if (Gtin::normalize($gtin) === $facts['gtin']) {
                    return ['gtin listed on a product target'];
                }
            }
        }
        foreach ($ids->ids ?? [] as $id) {
            if ($id->authority !== 'moralcart.com' && in_array($id->authority . ' ' . $id->id, $facts['ids'], true)) {
                return ['product id listed on a product target'];
            }
        }
        // A maker's part number is listed under the maker's own domain. It matches an item
        // of that maker that carries the same number.
        if ($facts['mpn'] !== null) {
            foreach ($ids->ids ?? [] as $id) {
                if (mb_strtolower($id->id, 'UTF-8') !== $facts['mpn']) {
                    continue;
                }
                foreach ($facts['brands'] as $brand => $route) {
                    if (in_array(Domain::registrable($id->authority), $this->registry->domainsOf($brand), true)) {
                        $route = in_array($brand, $facts['named'], true) ? 'brand name' : $route;
                        return [$route . ' -> mc:brand:' . $brand, 'part number listed on a product target'];
                    }
                }
            }
        }
        foreach ($ids->ids ?? [] as $id) {
            if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:product:')) {
                $product = substr($id->id, 11);
                if (isset($facts['products'][$product])) {
                    return [$facts['products'][$product] . ' -> ' . $id->id, 'product targeted by its registry id'];
                }
            }
        }
        return null;
    }

    /** Steps 2 and 3: a resolved brand, or the brand as text, against brand targets. */
    private function brand(stdClass $target, stdClass $ids, array $facts): ?array
    {
        $registryIds = [];
        foreach ($ids->ids ?? [] as $id) {
            if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:brand:')) {
                $registryIds[] = substr($id->id, 9);
            }
        }
        foreach ($registryIds as $brand) {
            if (isset($facts['brands'][$brand])) {
                return [$facts['brands'][$brand] . ' -> mc:brand:' . $brand, 'brand targeted directly'];
            }
        }
        // A target with no registry ID is matched by its name, exactly, after the name steps.
        if ($registryIds === []) {
            $name = NameNormalizer::normalize($target->name);
            foreach ($facts['brands'] as $brand => $route) {
                if (in_array($name, $this->registry->namesOf($brand), true)) {
                    return [$route . ' -> mc:brand:' . $brand, 'brand targeted by name'];
                }
            }
            if ($name !== '' && $name === $facts['brandText']) {
                return ['brand targeted by name'];
            }
        }
        return null;
    }

    /** Step 4: the category of the product entry, and the categories above it. */
    private function category(stdClass $ids, array $facts): ?array
    {
        foreach ($ids->taxonomy ?? [] as $entry) {
            if ($entry->name !== 'google' || !isset($facts['categories'][$entry->id])) {
                continue;
            }
            [$route, $product, $depth] = $facts['categories'][$entry->id];
            return [
                "$route -> mc:product:$product",
                'product category ' . $this->registry->categoriesOf($product)[0],
                $depth === 0 ? 'category targeted directly' : "category under a targeted category {$entry->id}",
            ];
        }
        return null;
    }

    /**
     * Steps 5 and 6: a brand against the brands a parent target lists, and against the newest
     * version of the reference list the target was written out from.
     *
     * @return ?array{path: list<string>, newerThanFile: bool}
     */
    private function parent(stdClass $target, stdClass $ids, array $facts, string $asOf): ?array
    {
        $live = $this->liveReference($target, $asOf);
        $listed = array_map(NameNormalizer::normalize(...), $ids->brands ?? []);

        foreach ($facts['brands'] as $brand => $route) {
            // The reference list no longer names this brand: the removal is taken up at once.
            if ($live !== null && in_array($brand, $live['removed'], true)) {
                continue;
            }
            if (array_intersect($this->registry->namesOf($brand), $listed) !== []) {
                return ['path' => [$route . ' -> mc:brand:' . $brand, 'brand listed on a parent target'], 'newerThanFile' => false];
            }
        }
        if ($facts['brands'] === [] && $facts['brandText'] !== null && in_array($facts['brandText'], $listed, true)) {
            return ['path' => ['brand listed on a parent target'], 'newerThanFile' => false];
        }
        if (self::listsDomain($ids, $facts)) {
            return ['path' => ['domain listed on a parent target'], 'newerThanFile' => false];
        }
        // The reference list has gained this brand since the campaign was published.
        if ($live !== null) {
            foreach ($facts['brands'] as $brand => $route) {
                if (in_array($brand, $live['added'], true)) {
                    return [
                        'path' => [$route . ' -> mc:brand:' . $brand, 'brand listed in ' . $live['label'], 'reference list of a parent target'],
                        'newerThanFile' => true,
                    ];
                }
            }
        }
        return null;
    }

    /**
     * What the newest version of a target's reference list says beyond the version the
     * target was written out from.
     *
     * @return ?array{label: string, added: list<string>, removed: list<string>}
     */
    private function liveReference(stdClass $target, string $asOf): ?array
    {
        if (!isset($target->x_source)) {
            return null;
        }
        $written = $this->library->version($target->x_source->list, $target->x_source->version);
        $newest = $this->library->newest($target->x_source->list, $asOf);
        if ($written === null || $newest === null || $newest['version'] === $written['version']) {
            return null;
        }
        if (isset($newest['data']->dates->expires) && $asOf > $newest['data']->dates->expires) {
            return null;
        }
        $subjects = static function (stdClass $list): array {
            $brands = [];
            foreach ($list->assertions ?? [] as $assertion) {
                if (str_starts_with($assertion->subject, 'mc:brand:')) {
                    $brands[] = substr($assertion->subject, 9);
                }
            }
            return $brands;
        };
        $before = $subjects($written['data']);
        $after = $subjects($newest['data']);
        return [
            'label' => $this->library->label($target->x_source->list) . ' ' . $newest['version'],
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ];
    }

    private static function listsDomain(stdClass $ids, array $facts): bool
    {
        if ($facts['domain'] === null) {
            return false;
        }
        foreach ($ids->domains ?? [] as $domain) {
            if (Domain::registrable($domain) === $facts['domain']) {
                return true;
            }
        }
        return false;
    }

    /** Two versions hold the same target when its type, name, action and weight are the same. */
    private static function targetKey(stdClass $target): string
    {
        return json_encode([$target->type, NameNormalizer::normalize($target->name), $target->action, $target->weight ?? null]);
    }

    /** @return array<string, mixed> */
    private static function compensation(stdClass $written): array
    {
        $shown = ['received' => $written->received, 'type' => $written->type ?? []];
        if (isset($written->disclosure_url)) {
            $shown['disclosure_url'] = $written->disclosure_url;
        }
        return $shown;
    }

    /**
     * The cart summary. Counts only: nothing in it reads as pass or fail.
     *
     * @param list<array<string, mixed>> $results
     * @return array<string, mixed>
     */
    public static function summary(array $results): array
    {
        $summary = ['items' => count($results), 'unresolved' => 0, 'matched' => 0, 'by_action' => [], 'by_list' => []];
        $lists = [];
        foreach ($results as $result) {
            if ($result['resolved']['brands'] === [] && $result['resolved']['products'] === []) {
                $summary['unresolved']++;
            }
            if ($result['matches'] !== []) {
                $summary['matched']++;
            }
            // An item counts once for each action and once for each list, however many targets matched.
            foreach (array_unique(array_column($result['matches'], 'action')) as $action) {
                $summary['by_action'][$action] = ($summary['by_action'][$action] ?? 0) + 1;
            }
            foreach (array_unique(array_column($result['matches'], 'list')) as $list) {
                $lists[$list] = ($lists[$list] ?? 0) + 1;
            }
        }
        foreach ($lists as $list => $count) {
            $summary['by_list'][] = ['list' => $list, 'items' => $count];
        }
        return $summary;
    }
}
