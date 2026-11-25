<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ArticleLine;
use App\Article\ArticlePage;
use App\Article\ListCursor;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ArticleRepositoryTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    private const string READER = 'did:plc:pagereader567abcdefghijk';
    private const string A = 'https://a.fake.test/feed.xml';
    private const string B = 'https://b.fake.test/feed.xml';
    private const string NOT_FOLLOWED = 'https://c.fake.test/feed.xml';

    protected function setUp(): void
    {
        self::resetTheReading();
        self::service(AccountRepository::class)
            ->recordLogin(Did::fromString(self::READER), Handle::fromString('reader.fake.test'));
        self::followInTheIndex(self::READER, [self::A => 'Feed A', self::B => null]);
        self::addArticles(self::A, count: 40, from: '2026-11-01 00:30:00', prefix: 'A');
        self::addArticles(self::B, count: 30, from: '2026-11-01 00:00:00', prefix: 'B');
        self::addArticles(self::NOT_FOLLOWED, count: 10, from: '2026-11-02 00:00:00', prefix: 'C');
    }

    public function testThePagesHoldTheArticlesOfTheFollowedFeedsOnceTheMostRecentFirst(): void
    {
        $first = $this->older(null);
        $second = $this->older($first->older);

        static::assertCount(ArticlePage::SIZE, $first->lines);
        static::assertNull($first->newer);
        static::assertCount(20, $second->lines);
        static::assertNull($second->older);
        $titles = self::titles([...$first->lines, ...$second->lines]);
        static::assertCount(70, array_unique($titles));
        static::assertSame(
            ['A 39', 'A 38', 'A 37', 'A 36', 'A 35', 'A 34', 'A 33', 'A 32', 'A 31', 'A 30', 'A 29', 'B 29', 'A 28'],
            \array_slice($titles, offset: 0, length: 13),
        );
        static::assertSame([], array_filter($titles, static fn(string $title): bool => str_starts_with($title, 'C')));
        static::assertSame('Feed A', $first->lines[0]->feed->title);
        static::assertSame('https://b.fake.test/feed.xml', $first->lines[11]->feed->title);
    }

    public function testAPageThatStartsSomewhereStaysTheSameWhenArticlesArrive(): void
    {
        $cursor = $this->older(null)->older;
        $second = $this->older($cursor);

        self::addArticles(self::A, count: 5, from: '2026-11-10 00:00:00', prefix: 'New');

        static::assertSame(self::titles($second->lines), self::titles($this->older($cursor)->lines));
        static::assertSame(['New 4'], \array_slice(self::titles($this->older(null)->lines), offset: 0, length: 1));
    }

    public function testThePageOfNewerArticlesIsThePageBefore(): void
    {
        $first = $this->older(null);
        $second = $this->older($first->older);
        static::assertNotNull($second->newer);

        $back = ArticlePage::newerThan(
            self::service(ArticleRepository::class)
                ->findLines(self::did(), feedKey: null, before: null, after: $second->newer),
            $second->newer,
        );

        static::assertSame(self::titles($first->lines), self::titles($back->lines));
        static::assertNull($back->newer);
        static::assertEquals($first->older, $back->older);
    }

    public function testThePageOfAFeedHoldsItsArticlesOnly(): void
    {
        $lines = self::service(ArticleRepository::class)
            ->findLines(self::did(), self::feedAddress(self::B)->recordKey(), before: null, after: null);

        static::assertCount(30, $lines);
        static::assertSame('B 29', $lines[0]->title);
    }

    public function testAFeedThatTheAccountDoesNotFollowHasNoPage(): void
    {
        static::assertSame(
            [],
            self::service(ArticleRepository::class)
                ->findLines(self::did(), self::feedAddress(self::NOT_FOLLOWED)->recordKey(), before: null, after: null),
        );
    }

    private function older(?ListCursor $before): ArticlePage
    {
        return ArticlePage::olderThan(
            self::service(ArticleRepository::class)
                ->findLines(self::did(), feedKey: null, before: $before, after: null),
            $before,
        );
    }

    /**
     * @param list<ArticleLine> $lines
     *
     * @return list<string>
     */
    private static function titles(array $lines): array
    {
        return array_map(static fn(ArticleLine $line): string => $line->title, $lines);
    }

    private static function did(): Did
    {
        return Did::fromString(self::READER);
    }
}
