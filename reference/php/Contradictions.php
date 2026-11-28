<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Reference for `contradictions`: where two followed lists disagree about the same target.
 *
 * Two lists disagree when one asks to block or avoid a target and another asks to prefer
 * it. This reports that they do. It does not say which one is right, and it ranks nothing.
 *
 * A contradiction is about a target, not about an item. A category on one list and a brand
 * on another can both match one tin of tuna, and `check` shows that for the item. It is
 * not reported here.
 */
final class Contradictions
{
    public function __construct(private Registry $registry, private Library $library)
    {
    }

    /**
     * @param list<stdClass> $follows entries as a buyer.md writes them
     * @return list<array{about: array<string, string>, positions: list<array<string, mixed>>}>
     */
    public function find(array $follows, string $asOf): array
    {
        /** @var array<string, array{about: array<string, string>, positions: list<array<string, mixed>>}> $subjects */
        $subjects = [];
        foreach ($follows as $follow) {
            if (($follow->mode ?? 'advise') === 'watch') {
                continue;
            }
            $current = $this->library->newest($follow->url, $asOf);
            if ($current === null || (isset($current['data']->x_expires) && $asOf > $current['data']->x_expires)) {
                continue;
            }
            foreach ($current['data']->targets as $index => $target) {
                if (isset($target->expires) && $asOf > $target->expires) {
                    continue;
                }
                $position = ['list' => $this->library->label($follow->url), 'version' => $current['version'], 'target' => $index, 'action' => $target->action];
                if (isset($target->weight)) {
                    $position['weight'] = $target->weight;
                }
                foreach ($this->subjectsOf($target) as [$key, $about, $through]) {
                    $subjects[$key]['about'] = $about;
                    $subjects[$key]['positions'][] = $through === null ? $position : $position + ['through' => $through];
                }
            }
        }

        $found = [];
        foreach ($subjects as $subject) {
            $against = [];
            $for = [];
            $direct = false;
            foreach ($subject['positions'] as $position) {
                if ($position['action'] === 'prefer') {
                    $for[$position['list']] = true;
                } else {
                    $against[$position['list']] = true;
                }
                $direct = $direct || !isset($position['through']);
            }
            // Two different lists, on opposite sides. When every position reaches a brand
            // only through the same kind of parent target, the parent's own entry says it.
            if ($direct && $for !== [] && $against !== [] && count($for + $against) > 1) {
                $found[] = $subject;
            }
        }
        return $found;
    }

    /**
     * What a target is about, in a form two lists can share.
     *
     * @return list<array{string, array<string, string>, ?string}> key, description, and how the target reaches it when not directly
     */
    private function subjectsOf(stdClass $target): array
    {
        $ids = $target->identifiers ?? new stdClass();
        $subjects = [];
        switch ($target->type) {
            case 'brand':
                $brands = [];
                foreach ($ids->ids ?? [] as $id) {
                    if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:brand:')) {
                        $brands[] = substr($id->id, 9);
                    }
                }
                if ($brands === []) {
                    $brands = $this->registry->brandsNamed($target->name);
                }
                foreach ($brands as $brand) {
                    $subjects[] = ["brand:$brand", ['type' => 'brand', 'id' => "mc:brand:$brand"], null];
                }
                if ($brands === []) {
                    $name = NameNormalizer::normalize($target->name);
                    $subjects[] = ["brand-name:$name", ['type' => 'brand', 'name' => $target->name], null];
                }
                break;
            case 'parent':
                $subjects[] = ['parent:' . NameNormalizer::normalize($target->name), ['type' => 'parent', 'name' => $target->name], null];
                // The brands a parent target lists are reached through it.
                foreach ($ids->brands ?? [] as $name) {
                    foreach ($this->registry->brandsNamed($name) as $brand) {
                        $subjects[] = ["brand:$brand", ['type' => 'brand', 'id' => "mc:brand:$brand"], 'parent target ' . $target->name];
                    }
                }
                break;
            case 'vendor':
                foreach ($ids->domains ?? [] as $domain) {
                    $domain = Domain::registrable($domain) ?? $domain;
                    $subjects[] = ["vendor:$domain", ['type' => 'vendor', 'domain' => $domain], null];
                }
                break;
            case 'category':
                foreach ($ids->taxonomy ?? [] as $entry) {
                    if ($entry->name === 'google') {
                        $subjects[] = ["category:{$entry->id}", ['type' => 'category', 'taxonomy' => 'google', 'id' => $entry->id], null];
                    }
                }
                break;
            case 'product':
                $products = [];
                foreach ($ids->ids ?? [] as $id) {
                    if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:product:')) {
                        $products[substr($id->id, 11)] = true;
                    }
                }
                foreach ($ids->gtins ?? [] as $gtin) {
                    $gtin = Gtin::normalize($gtin);
                    $entries = $gtin === null ? [] : $this->registry->productsByGtin($gtin);
                    foreach ($entries as $product) {
                        $products[$product] = true;
                    }
                    if ($gtin !== null && $entries === []) {
                        $subjects[] = ["gtin:$gtin", ['type' => 'product', 'gtin' => $gtin], null];
                    }
                }
                foreach (array_keys($products) as $product) {
                    $subjects[] = ["product:$product", ['type' => 'product', 'id' => "mc:product:$product"], null];
                }
                break;
        }
        return $subjects;
    }
}
