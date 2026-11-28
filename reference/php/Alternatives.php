<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Reference for `alternatives`: what the followed lists offer in place of an item.
 *
 * Two kinds, kept apart:
 *   named      the alternatives a publisher wrote on a target that asks to block or avoid
 *              this item. They are the publisher's own words.
 *   preferred  brands and products that a followed list asks to prefer, and that the
 *              registry places in the same category as this item.
 *
 * It lists what the lists say. It does not rank the entries or choose one.
 */
final class Alternatives
{
    public function __construct(private Registry $registry, private Library $library, private Matcher $matcher)
    {
    }

    /**
     * @param stdClass $item an item, as `check` takes it
     * @param list<stdClass> $follows entries as a buyer.md writes them
     * @return array{named: list<array<string, mixed>>, preferred: list<array<string, mixed>>}
     */
    public function for(stdClass $item, array $follows, string $asOf): array
    {
        $named = [];
        $preferred = [];
        $itemBrands = [];
        $itemProducts = [];
        $categories = [];

        foreach ($follows as $follow) {
            $checked = $this->matcher->check([$item], [$follow], $asOf)['items'][0];
            $itemBrands = array_map(static fn(string $id): string => substr($id, 9), $checked['resolved']['brands']);
            $itemProducts = array_map(static fn(string $id): string => substr($id, 11), $checked['resolved']['products']);
            foreach ($checked['matches'] as $match) {
                if ($match['action'] === 'prefer') {
                    continue;
                }
                $target = $this->library->version($follow->url, $match['version'])['data']->targets[$match['target']];
                foreach ($target->alternatives ?? [] as $alternative) {
                    $named[] = (array) $alternative + ['list' => $match['list'], 'version' => $match['version'], 'target' => $match['target']];
                }
            }
        }
        foreach ($itemProducts as $product) {
            if ($this->registry->categoryOf($product) !== null) {
                $categories[$this->registry->categoryOf($product)] = true;
            }
        }

        foreach ($follows as $follow) {
            if (($follow->mode ?? 'advise') === 'watch' || $categories === []) {
                continue;
            }
            $current = $this->library->newest($follow->url, $asOf);
            if ($current === null || (isset($current['data']->x_expires) && $asOf > $current['data']->x_expires)) {
                continue;
            }
            foreach ($current['data']->targets as $index => $target) {
                if ($target->action !== 'prefer' || (isset($target->expires) && $asOf > $target->expires)) {
                    continue;
                }
                foreach ($this->offered($target, $itemBrands, $itemProducts) as $id => $product) {
                    $category = $this->registry->categoryOf($product);
                    if ($category === null || !isset($categories[$category])) {
                        continue;
                    }
                    $entry = [str_starts_with($id, 'mc:brand:') ? 'brand' : 'product' => $id, 'name' => $target->name, 'category' => $category,
                        'list' => $this->library->label($follow->url), 'version' => $current['version'], 'target' => $index, 'action' => 'prefer'];
                    if (isset($target->weight)) {
                        $entry['weight'] = $target->weight;
                    }
                    if (isset($current['data']->x_compensation)) {
                        $written = $current['data']->x_compensation;
                        $entry['compensation'] = ['received' => $written->received, 'type' => $written->type ?? []]
                            + (isset($written->disclosure_url) ? ['disclosure_url' => $written->disclosure_url] : []);
                    }
                    $preferred[] = $entry;
                    break; // one entry for a target, however many of its products share the category
                }
            }
        }
        return ['named' => $named, 'preferred' => $preferred];
    }

    /**
     * The registry products a preferred target stands for, leaving out the item itself.
     *
     * @return array<string, string> registry ID of the brand or product => one of its products
     */
    private function offered(stdClass $target, array $itemBrands, array $itemProducts): array
    {
        $ids = $target->identifiers ?? new stdClass();
        $offered = [];
        if ($target->type === 'brand') {
            $brands = [];
            foreach ($ids->ids ?? [] as $id) {
                if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:brand:')) {
                    $brands[] = substr($id->id, 9);
                }
            }
            $brands = $brands !== [] ? $brands : $this->registry->brandsNamed($target->name);
            foreach (array_diff($brands, $itemBrands) as $brand) {
                foreach ($this->registry->productsOf($brand) as $product) {
                    $offered["mc:brand:$brand"] ??= $product;
                    // Prefer a product that has a category, so the caller can compare it.
                    if ($this->registry->categoryOf($product) !== null && $this->registry->categoryOf($offered["mc:brand:$brand"]) === null) {
                        $offered["mc:brand:$brand"] = $product;
                    }
                }
            }
        } elseif ($target->type === 'product') {
            foreach ($ids->ids ?? [] as $id) {
                if ($id->authority === 'moralcart.com' && str_starts_with($id->id, 'mc:product:')
                    && $this->registry->hasProduct(substr($id->id, 11)) && !in_array(substr($id->id, 11), $itemProducts, true)) {
                    $offered[$id->id] = substr($id->id, 11);
                }
            }
        }
        return $offered;
    }
}
