<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * What some articles of a feed add to its rows of feed_section: each article counts in the row of its site, path '',
 * then in each of its sections, with the date of the oldest article of each row.
 */
final class SectionCounts
{
    /**
     * @var array<string, array<string, array{count: int, first: string}>> by site, then by path: neither reads as an
     *                                                                     integer key, as a host of digits only is an
     *                                                                     IPv4 address and a path starts with a slash
     */
    private array $counts = [];

    /**
     * @param string $publishedAt as the database writes a date, "2026-12-07 08:00:00", which sorts as text
     */
    public function add(?string $address, string $publishedAt): void
    {
        $sections = ArticleSections::of($address);
        foreach (['', ...$sections->paths] as $path) {
            $row = $this->counts[$sections->site][$path] ?? ['count' => 0, 'first' => $publishedAt];
            $this->counts[$sections->site][$path] = [
                'count' => $row['count'] + 1,
                'first' => min($row['first'], $publishedAt),
            ];
        }
    }

    /**
     * @return \Generator<int, array{site: string, path: string, count: int, first: string}>
     */
    public function rows(): \Generator
    {
        foreach ($this->counts as $site => $paths) {
            foreach ($paths as $path => $row) {
                yield ['site' => $site, 'path' => $path, ...$row];
            }
        }
    }
}
