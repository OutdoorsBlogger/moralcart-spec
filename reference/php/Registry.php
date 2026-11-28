<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use RuntimeException;

/**
 * A registry snapshot held in memory for matching: brands with their names and domains,
 * product entries with their identifiers, and the category tree by ID.
 *
 * It reads a folder of NDJSON files, one JSON object per line. conformance/README.md
 * describes the rows. The snapshot's final format is not decided: this class reads the
 * rows the registry build writes today.
 */
final class Registry
{
    /** @var array<string, string> brand slug => primary name */
    private array $brands = [];
    /** @var array<string, list<string>> normalized name => brand slugs */
    private array $brandsByName = [];
    /** @var array<string, list<string>> brand slug => normalized names */
    private array $namesByBrand = [];
    /** @var array<string, list<string>> registrable domain => brand slugs */
    private array $brandsByDomain = [];
    /** @var array<string, list<string>> brand slug => registrable domains */
    private array $domainsByBrand = [];
    /** @var array<string, array{brand: string, category: ?string, name: string}> product slug => entry */
    private array $products = [];
    /** @var array<string, list<string>> "type|authority|value" => product slugs */
    private array $productsByIdentifier = [];
    /** @var array<string, list<string>> normalized name => product slugs */
    private array $productsByName = [];
    /** @var array<string, ?string> category ID => parent ID */
    private array $categoryParent = [];

    public static function load(string $folder): self
    {
        $registry = new self();
        foreach (self::rows("$folder/brands.ndjson") as $row) {
            $registry->brands[$row['slug']] = $row['primary_name'];
        }
        foreach (self::rows("$folder/brand_aliases.ndjson") as $row) {
            $registry->brandsByName[$row['normalized']][] = $row['brand'];
            $registry->namesByBrand[$row['brand']][] = $row['normalized'];
        }
        foreach (self::rows("$folder/brand_identifiers.ndjson") as $row) {
            if ($row['type'] === 'domain') {
                $registry->brandsByDomain[$row['value']][] = $row['brand'];
                $registry->domainsByBrand[$row['brand']][] = $row['value'];
            }
        }
        foreach (self::rows("$folder/products.ndjson") as $row) {
            $registry->products[$row['slug']] = [
                'brand' => $row['brand'],
                'category' => $row['category'] === null ? null : (string) $row['category'],
                'name' => $row['name'],
            ];
        }
        foreach (self::rows("$folder/product_aliases.ndjson") as $row) {
            $registry->productsByName[$row['normalized']][] = $row['product'];
        }
        foreach (self::rows("$folder/product_identifiers.ndjson") as $row) {
            $registry->productsByIdentifier[self::key($row['type'], $row['authority'] ?? null, $row['value'])][] = $row['product'];
        }
        foreach (self::rows("$folder/categories.ndjson") as $row) {
            $registry->categoryParent[(string) $row['id']] = $row['parent_id'] === null ? null : (string) $row['parent_id'];
        }
        return $registry;
    }

    public function hasBrand(string $slug): bool
    {
        return isset($this->brands[$slug]);
    }

    public function hasProduct(string $slug): bool
    {
        return isset($this->products[$slug]);
    }

    /** @return list<string> the brands that carry this name, after normalization */
    public function brandsNamed(string $name): array
    {
        return $this->brandsByName[NameNormalizer::normalize($name)] ?? [];
    }

    /** @return list<string> the brands whose own site is at this registrable domain */
    public function brandsAtDomain(string $domain): array
    {
        return $this->brandsByDomain[$domain] ?? [];
    }

    /** @return list<string> the registrable domains of a brand's own sites */
    public function domainsOf(string $brand): array
    {
        return $this->domainsByBrand[$brand] ?? [];
    }

    /** @return list<string> every normalized name of a brand */
    public function namesOf(string $brand): array
    {
        return $this->namesByBrand[$brand] ?? [];
    }

    /** @return list<string> */
    public function productsByGtin(string $gtin14): array
    {
        return $this->productsByIdentifier[self::key('gtin', null, $gtin14)] ?? [];
    }

    /**
     * A part number means something only next to its maker, so a match looks it up within
     * brands. Part numbers are compared without regard to case.
     *
     * @param list<string> $brands
     * @return list<string>
     */
    public function productsByPartNumber(string $partNumber, array $brands): array
    {
        return array_values(array_filter(
            $this->productsWithPartNumber($partNumber),
            fn(string $product): bool => in_array($this->products[$product]['brand'], $brands, true)
        ));
    }

    /** @return list<string> every product that carries this part number, whatever its brand */
    public function productsWithPartNumber(string $partNumber): array
    {
        return $this->productsByIdentifier[self::key('part_number', null, $partNumber)] ?? [];
    }

    /** @return list<string> the products that carry exactly this name, after normalization */
    public function productsNamed(string $name): array
    {
        return $this->productsByName[NameNormalizer::normalize($name)] ?? [];
    }

    /** @return list<string> the products of a brand */
    public function productsOf(string $brand): array
    {
        return array_keys(array_filter($this->products, static fn(array $entry): bool => $entry['brand'] === $brand));
    }

    /** The product's own category, or null when it has none. */
    public function categoryOf(string $product): ?string
    {
        return $this->products[$product]['category'];
    }

    /** @return list<string> the products that carry this ID from an outside catalog */
    public function productsByOutsideId(string $authority, string $id): array
    {
        return array_merge(
            $this->productsByIdentifier[self::key('upid', $authority, $id)] ?? [],
            $this->productsByIdentifier[self::key('other', $authority, $id)] ?? []
        );
    }

    public function brandOf(string $product): string
    {
        return $this->products[$product]['brand'];
    }

    /** @return list<string> the product's category and every category above it, nearest first */
    public function categoriesOf(string $product): array
    {
        $chain = [];
        $category = $this->products[$product]['category'];
        while ($category !== null && !in_array($category, $chain, true)) {
            $chain[] = $category;
            $category = $this->categoryParent[$category] ?? null;
        }
        return $chain;
    }

    private static function key(string $type, ?string $authority, string $value): string
    {
        // Only a GTIN is compared as written. Every other value is compared without regard to case.
        return $type . '|' . ($authority ?? '') . '|' . ($type === 'gtin' ? $value : mb_strtolower($value, 'UTF-8'));
    }

    /** @return iterable<array<string, mixed>> */
    private static function rows(string $file): iterable
    {
        if (!is_file($file)) {
            throw new RuntimeException("$file is missing");
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            yield json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }
    }
}
