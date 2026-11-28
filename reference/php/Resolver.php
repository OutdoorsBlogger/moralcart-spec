<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use stdClass;

/**
 * Reference for `resolve`: what one identifier leads to in the registry.
 *
 * It returns candidates and decides nothing. A name can belong to several brands, and
 * every one of them comes back. No confidence number is worked out here: lookups are exact.
 */
final class Resolver
{
    public function __construct(private Registry $registry)
    {
    }

    /**
     * @param stdClass $query one of: { text }, { gtin }, { mpn }, { id: { authority, id } }, { domain }, { url }
     * @return array{brands: list<string>, products: list<string>, domain: ?string}
     */
    public function resolve(stdClass $query): array
    {
        $brands = [];
        $products = [];
        $domain = null;

        if (isset($query->gtin) && ($gtin = Gtin::normalize($query->gtin)) !== null) {
            $products = $this->registry->productsByGtin($gtin);
        }
        if (isset($query->mpn)) {
            // With nothing but a part number, every product that carries it is a candidate.
            $products = $this->registry->productsWithPartNumber($query->mpn);
        }
        if (isset($query->id)) {
            if ($query->id->authority !== 'moralcart.com') {
                $products = $this->registry->productsByOutsideId($query->id->authority, $query->id->id);
            } elseif (str_starts_with($query->id->id, 'mc:product:') && $this->registry->hasProduct(substr($query->id->id, 11))) {
                $products = [substr($query->id->id, 11)];
            } elseif (str_starts_with($query->id->id, 'mc:brand:') && $this->registry->hasBrand(substr($query->id->id, 9))) {
                $brands = [substr($query->id->id, 9)];
            }
        }
        if (isset($query->text)) {
            $brands = $this->registry->brandsNamed($query->text);
            $products = $this->registry->productsNamed($query->text);
        }
        if (isset($query->domain) || isset($query->url)) {
            $domain = Domain::registrable($query->domain ?? $query->url);
            if ($domain !== null) {
                $brands = $this->registry->brandsAtDomain($domain);
            }
        }

        foreach ($products as $product) {
            $brands[] = $this->registry->brandOf($product);
        }
        return [
            'brands' => array_map(static fn(string $slug): string => "mc:brand:$slug", array_values(array_unique($brands))),
            'products' => array_map(static fn(string $slug): string => "mc:product:$slug", array_values(array_unique($products))),
            'domain' => $domain,
        ];
    }
}
