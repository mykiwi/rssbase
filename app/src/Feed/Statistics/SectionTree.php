<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * The tree of the sections of a feed, from the rows of feed_section. A section that holds a single article in all the
 * history of the feed is no section: its article counts in the section that holds it. The articles without a web
 * address, or at the root of their site, are the articles without a section, last.
 */
final readonly class SectionTree
{
    /**
     * @param array<string, array<string, list<array{site: string, path: string, count: int, first: string}>>> $sections
     *        by site, then by the section that holds them
     */
    private function __construct(
        private array $sections,
        private int $total,
        private \DateTimeImmutable $since,
        private \DateTimeImmutable $today,
    ) {}

    /**
     * @param list<array{site: string, path: string, count: int, first: string}> $rows
     *
     * @param \DateTimeImmutable                                                $since the first day of the statistics,
     *                                                                                  where the rate of a line that
     *                                                                                  starts earlier starts
     *
     * @return list<Section> the sites when the articles of the feed come from several, else the sections of its site
     */
    public static function of(array $rows, int $total, \DateTimeImmutable $since, \DateTimeImmutable $today): array
    {
        $sites = [];
        $sections = [];
        foreach ($rows as $row) {
            if ('' === $row['site']) {
                continue;
            }

            if ('' === $row['path']) {
                $sites[$row['site']] = $row;
                continue;
            }

            $sections[$row['site']][self::parent($row['path'])][] = $row;
        }

        $tree = new self($sections, $total, $since, $today);
        if (\count($sites) <= 1) {
            $site = array_key_first($sites);

            return $tree->withUnsorted(null === $site ? [] : $tree->sectionsOf($site, '/'), $total);
        }

        $lines = [];
        foreach ($sites as $site => $row) {
            // A site without sections does not unfold on its articles without a section alone.
            $sections = $tree->sectionsOf($site, '/');
            $lines[] = $tree->line(
                $site,
                $row['count'],
                $row['first'],
                [] === $sections ? [] : $tree->withUnsorted($sections, $row['count']),
            );
        }

        return $tree->withUnsorted($lines, $total);
    }

    /**
     * @return list<Section>
     */
    private function sectionsOf(string $site, string $parent): array
    {
        $lines = [];
        foreach ($this->sections[$site][$parent] ?? [] as $row) {
            if ($row['count'] <= 1) {
                continue;
            }

            $lines[] = $this->line($row['path'], $row['count'], $row['first'], $this->sectionsOf($site, $row['path']));
        }

        return $lines;
    }

    /**
     * @param list<Section> $children
     */
    private function line(string $name, int $count, string $first, array $children): Section
    {
        return new Section(
            $name,
            $count,
            $count / $this->total,
            FeedStatistics::rate(
                $count,
                max(new \DateTimeImmutable($first, new \DateTimeZone('UTC')), $this->since),
                $this->today,
            ),
            self::sorted($children),
        );
    }

    /**
     * @param list<Section> $lines
     * @param int           $count the articles of what holds the lines
     *
     * @return list<Section> the lines, the most furnished first, then the articles that they leave out
     */
    private function withUnsorted(array $lines, int $count): array
    {
        $unsorted = $count - array_sum(array_map(static fn(Section $line): int => $line->count, $lines));
        $lines = self::sorted($lines);

        return (
            $unsorted > 0 ? [...$lines, new Section(null, $unsorted, $unsorted / $this->total, perDay: null)] : $lines
        );
    }

    /**
     * @param list<Section> $lines
     *
     * @return list<Section> the most furnished first, then in alphabetical order
     */
    private static function sorted(array $lines): array
    {
        $collator = new \Collator('root');
        usort($lines, static function (Section $a, Section $b) use ($collator): int {
            $byCount = $b->count <=> $a->count;

            return 0 !== $byCount ? $byCount : (int) $collator->compare((string) $a->name, (string) $b->name);
        });

        return $lines;
    }

    /**
     * "/sport/" for "/sport/tennis-de-table/", "/" for "/sport/".
     */
    private static function parent(string $path): string
    {
        return substr($path, offset: 0, length: (int) strrpos(rtrim($path, characters: '/'), needle: '/') + 1);
    }
}
