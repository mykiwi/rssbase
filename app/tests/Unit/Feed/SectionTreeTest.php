<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\Statistics\Section;
use App\Feed\Statistics\SectionTree;
use PHPUnit\Framework\TestCase;

final class SectionTreeTest extends TestCase
{
    private const string TODAY = '2026-12-07';

    public function testASectionOfASingleArticleCountsInTheSectionThatHoldsIt(): void
    {
        $tree = self::tree([
            self::row('lemonde.fr', '', 10),
            self::row('lemonde.fr', '/sport/', 6),
            self::row('lemonde.fr', '/sport/tennis/', 3),
            self::row('lemonde.fr', '/sport/tennis/coupe/', 1),
            self::row('lemonde.fr', '/sport/article/', 1),
            self::row('lemonde.fr', '/culture/', 2),
            self::row('lemonde.fr', '/politique/', 1),
        ], total: 10);

        static::assertSame(
            [
                ['/sport/', 6, [['/sport/tennis/', 3, []]]],
                ['/culture/', 2, []],
                [null, 2, []],
            ],
            self::shape($tree),
        );
    }

    public function testTheShareOfASectionIsTheShareOfAllTheArticlesOfTheFeedAtEveryLevel(): void
    {
        $tree = self::tree([
            self::row('lemonde.fr', '', 8),
            self::row('lemonde.fr', '/sport/', 4),
            self::row('lemonde.fr', '/sport/tennis/', 2),
        ], total: 8);

        static::assertSame(0.5, $tree[0]->share);
        static::assertSame(0.25, $tree[0]->children[0]->share);
        static::assertSame(0.5, $tree[1]->share);
    }

    public function testThePerDayOfASectionRunsFromItsFirstArticle(): void
    {
        $tree = self::tree([
            self::row('lemonde.fr', '', 30, first: '2026-11-08 06:00:00'),
            self::row('lemonde.fr', '/sport/', 15, first: '2026-12-03 23:59:00'),
            self::row('lemonde.fr', '/culture/', 2, first: '2026-12-07 05:00:00'),
        ], total: 30);

        static::assertSame(3.0, $tree[0]->perDay);
        static::assertSame(2.0, $tree[1]->perDay);
        static::assertNull($tree[2]->perDay);

        // The zero date of Hugo: the rate runs from the first day of the statistics instead.
        $aberrant = SectionTree::of(
            [
                self::row('blog.test', '', 14, first: '0001-01-01 00:00:00'),
                self::row('blog.test', '/a/', 14, first: '0001-01-01 00:00:00'),
            ],
            total: 14,
            since: new \DateTimeImmutable('2026-12-01'),
            today: new \DateTimeImmutable(self::TODAY),
        );
        static::assertSame(2.0, $aberrant[0]->perDay);
    }

    public function testSectionsOfAsManyArticlesGoInAlphabeticalOrder(): void
    {
        $tree = self::tree([
            self::row('blog.test', '', 6),
            self::row('blog.test', '/économie/', 2),
            self::row('blog.test', '/Culture/', 2),
            self::row('blog.test', '/sport/', 2),
        ], total: 6);

        static::assertSame(
            ['/Culture/', '/économie/', '/sport/'],
            array_map(static fn(Section $section): ?string => $section->name, $tree),
        );
    }

    public function testTheArticlesWithoutAnAddressGoWithThoseAtTheRootOfTheSite(): void
    {
        $tree = self::tree([
            self::row('', '', 3),
            self::row('blog.test', '', 5),
            self::row('blog.test', '/sport/', 4),
        ], total: 8);

        static::assertSame([['/sport/', 4, []], [null, 4, []]], self::shape($tree));
    }

    public function testAFeedOfSeveralSitesShowsTheSitesFirst(): void
    {
        $tree = self::tree([
            self::row('', '', 1),
            self::row('lequipe.fr', '', 3),
            self::row('lequipe.fr', '/Tennis-de-table/', 2),
            self::row('lemonde.fr', '', 6),
            self::row('lemonde.fr', '/sport/', 6),
            self::row('datagubbe.se', '', 2),
            self::row('datagubbe.se', '/keycurcab/', 1),
        ], total: 12);

        static::assertSame(
            [
                ['lemonde.fr', 6, [['/sport/', 6, []]]],
                ['lequipe.fr', 3, [['/Tennis-de-table/', 2, []], [null, 1, []]]],
                ['datagubbe.se', 2, []],
                [null, 1, []],
            ],
            self::shape($tree),
        );
        static::assertTrue($tree[0]->isSite());
        static::assertFalse($tree[0]->children[0]->isSite());
    }

    public function testAFeedWithoutAddressesHasOnlyArticlesWithoutASection(): void
    {
        static::assertSame([[null, 4, []]], self::shape(self::tree([self::row('', '', 4)], total: 4)));
    }

    /**
     * @param list<array{site: string, path: string, count: int, first: string}> $rows
     *
     * @return list<Section>
     */
    private static function tree(array $rows, int $total): array
    {
        return SectionTree::of(
            $rows,
            $total,
            since: new \DateTimeImmutable('2026-01-01'),
            today: new \DateTimeImmutable(self::TODAY),
        );
    }

    /**
     * @return array{site: string, path: string, count: int, first: string}
     */
    private static function row(string $site, string $path, int $count, string $first = '2026-12-01 08:00:00'): array
    {
        return ['site' => $site, 'path' => $path, 'count' => $count, 'first' => $first];
    }

    /**
     * @param list<Section> $tree
     *
     * @return list<array{?string, int, list<mixed>}>
     */
    private static function shape(array $tree): array
    {
        return array_map(static fn(Section $section): array => [
            $section->name,
            $section->count,
            self::shape($section->children),
        ], $tree);
    }
}
