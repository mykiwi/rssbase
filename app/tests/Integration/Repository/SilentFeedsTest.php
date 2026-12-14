<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedFailure;
use App\Repository\AccountRepository;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Repository\SilentFeeds;
use App\Subscription\Place;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * A feed is silent when its last reading succeeded and its last article is more than 3 months old, or, without an
 * article, its first reading that succeeded (rules 10 and 11 of the pitch of the story 018).
 */
final class SilentFeedsTest extends KernelTestCase
{
    use AddsArticles;
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private const string NOW = '2026-12-14 12:00:00';

    protected function setUp(): void
    {
        self::resetTheReading();
        self::service(AccountRepository::class)
            ->recordLogin(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                Handle::fromString(FakeAtProtoNetwork::ALICE),
            );
    }

    public function testAFeedIsSilentWhenItsLastArticleIsMoreThan3MonthsOldUnlessItFails(): void
    {
        self::feed('https://silent.fake.test/feed.xml', articlesFrom: '2026-08-10 10:00');
        self::feed('https://quiet.fake.test/feed.xml', articlesFrom: '2026-10-14 10:00');
        self::feed(
            'https://failing.fake.test/feed.xml',
            articlesFrom: '2026-06-01 10:00',
            failure: FeedFailure::NotFound,
        );
        self::feed('https://never-read.fake.test/feed.xml', articlesFrom: '2026-06-01 10:00', lastSucceededAt: null);

        static::assertSame(['https://silent.fake.test/feed.xml' => '2026-08-10'], self::silent());
    }

    public function testAFeedWithoutArticlesIsSilent3MonthsAfterItsFirstReadingThatSucceeded(): void
    {
        $empty = self::feed('https://empty.fake.test/feed.xml', articlesFrom: null);
        self::read($empty, '2026-08-01 10:00', FeedFailure::Unreachable);
        self::read($empty, '2026-09-01 10:00');
        $recent = self::feed('https://recent.fake.test/feed.xml', articlesFrom: null);
        self::read($recent, '2026-08-01 10:00', FeedFailure::Unreachable);
        self::read($recent, '2026-09-20 10:00');
        self::feed('https://unknown.fake.test/feed.xml', articlesFrom: null);

        static::assertSame(['https://empty.fake.test/feed.xml' => null], self::silent());
    }

    public function testAnArticleFromBefore1991CountsAsNoArticle(): void
    {
        $epoch = self::feed('https://epoch.fake.test/feed.xml', articlesFrom: '1970-01-01 00:00');
        self::read($epoch, '2026-11-01 10:00');
        $old = self::feed('https://old.fake.test/feed.xml', articlesFrom: '1970-01-01 00:00');
        self::read($old, '2026-08-01 10:00');

        static::assertSame(['https://old.fake.test/feed.xml' => null], self::silent());
    }

    /**
     * A feed, which silent() makes Alice follow, with an article on $articlesFrom, whose last reading failed or
     * succeeded, and whose last reading that succeeded took place on $lastSucceededAt.
     *
     * @return int the id of the feed
     */
    private static function feed(
        string $address,
        ?string $articlesFrom,
        ?FeedFailure $failure = null,
        ?string $lastSucceededAt = '2026-12-14 11:00:00',
    ): int {
        self::service(FeedRepository::class)->addMissing([self::feedAddress($address)], new \DateTimeImmutable());
        if (null !== $articlesFrom) {
            self::addArticles($address, count: 1, from: $articlesFrom);
        }

        $connection = self::service(Connection::class);
        $connection->executeStatement('UPDATE feed SET failure = :failure, last_succeeded_at = :succeeded WHERE url = :url', [
            'failure' => $failure?->value,
            'succeeded' => $lastSucceededAt,
            'url' => $address,
        ]);

        return (int) $connection->fetchOne('SELECT feed_id FROM feed WHERE url = ?', [$address]);
    }

    private static function read(int $feedId, string $at, ?FeedFailure $failure = null): void
    {
        self::service(FeedReadingRepository::class)->countReading($feedId, $failure, new \DateTimeImmutable($at));
    }

    /**
     * @return array<string, ?string> the day of the last article of each silent feed, by its address
     */
    private static function silent(): array
    {
        $addresses = self::service(Connection::class)->fetchAllKeyValue('SELECT record_key, url FROM feed');
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, array_fill_keys(
            array_map(strval(...), $addresses),
            value: null,
        ));
        self::mockTime(new \DateTimeImmutable(self::NOW));
        $silent = self::service(SilentFeeds::class)->of(Did::fromString(FakeAtProtoNetwork::ALICE_DID), Place::cases());
        $days = [];
        foreach ($silent as $key => $feed) {
            $days[(string) $addresses[$key]] = $feed->lastArticleDay?->format('Y-m-d');
        }

        return $days;
    }
}
