<?php

declare(strict_types=1);

namespace MoralCart\Spec;

use RuntimeException;
use stdClass;

/**
 * The list files a matcher can reach: every version of every list, by the list's address.
 *
 * On the service this is the database. For a client that matches locally it is the files
 * it has fetched. Here it is read from an index file, conformance/library.json.
 */
final class Library
{
    /** @var array<string, array{list: string, kind: string, versions: list<array{version: string, published: string, file: string, withdrawn?: string}>}> */
    private array $lists = [];
    /** @var array<string, stdClass> */
    private array $loaded = [];

    public function __construct(private string $root)
    {
    }

    public static function load(string $indexFile, string $root): self
    {
        $library = new self($root);
        $index = json_decode(file_get_contents($indexFile), true, 512, JSON_THROW_ON_ERROR);
        foreach ($index['lists'] as $entry) {
            usort($entry['versions'], static fn(array $a, array $b): int => [$a['published'], $a['version']] <=> [$b['published'], $b['version']]);
            $library->lists[$entry['url']] = ['list' => $entry['list'], 'kind' => $entry['kind'] ?? 'campaign', 'versions' => $entry['versions']];
        }
        return $library;
    }

    /** How a list is named in a match: "@handle/slug" on MoralCart, the address elsewhere. */
    public function label(string $url): string
    {
        return $this->lists[$url]['list'] ?? $url;
    }

    /**
     * The newest version published on or before a day and still served on it. A version
     * that was withdrawn keeps its place in the record and is no longer served.
     *
     * @return ?array{version: string, published: string, data: stdClass}
     */
    public function newest(string $url, string $asOf): ?array
    {
        $found = null;
        foreach ($this->lists[$url]['versions'] ?? [] as $version) {
            if ($version['published'] <= $asOf && !self::withdrawn($version, $asOf)) {
                $found = $version;
            }
        }
        return $found === null ? null : $this->open($found);
    }

    /**
     * Every version published on or before a day and still served on it, oldest first.
     *
     * @return list<array{version: string, published: string, data: stdClass}>
     */
    public function versions(string $url, string $asOf): array
    {
        $found = [];
        foreach ($this->lists[$url]['versions'] ?? [] as $version) {
            if ($version['published'] <= $asOf && !self::withdrawn($version, $asOf)) {
                $found[] = $this->open($version);
            }
        }
        return $found;
    }

    /**
     * The addresses of a publisher's lists: every list whose label starts with "@handle/".
     *
     * @param ?string $kind "campaign" or "reference" to have only that kind
     * @return list<string>
     */
    public function listsOf(string $handle, ?string $kind = null): array
    {
        return array_keys(array_filter(
            $this->lists,
            static fn(array $entry): bool => str_starts_with($entry['list'], "@$handle/") && ($kind === null || $entry['kind'] === $kind)
        ));
    }

    private static function withdrawn(array $version, string $asOf): bool
    {
        return isset($version['withdrawn']) && $version['withdrawn'] <= $asOf;
    }

    /** @return ?array{version: string, published: string, data: stdClass} */
    public function version(string $url, string $name): ?array
    {
        foreach ($this->lists[$url]['versions'] ?? [] as $version) {
            if ($version['version'] === $name) {
                return $this->open($version);
            }
        }
        return null;
    }

    /** @return array{version: string, published: string, data: stdClass} */
    private function open(array $version): array
    {
        $file = $this->root . '/' . $version['file'];
        if (!isset($this->loaded[$file])) {
            if (!is_file($file)) {
                throw new RuntimeException("$file is missing");
            }
            $this->loaded[$file] = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        }
        return ['version' => $version['version'], 'published' => $version['published'], 'data' => $this->loaded[$file]];
    }
}
