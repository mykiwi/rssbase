<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Article\ArticleBodies;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Feed\Refresh\ForgottenFeeds;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A feed that an account followed in private leaves RssBase, with its articles and their contents, once nobody follows
 * it.
 */
final class ForgottenFeedsTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    private const string LETTERS = 'https://letters.fake.test/feed.xml?token=s3cr3t';
    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const array EVERY_PLACE = [Place::Repository, Place::Local, Place::Space];

    protected function setUp(): void
    {
        self::resetTheReading();
        foreach ([
            FakeAtProtoNetwork::ALICE => FakeAtProtoNetwork::ALICE_DID,
            FakeAtProtoNetwork::BOB => FakeAtProtoNetwork::BOB_DID,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin(Did::fromString($did), Handle::fromString($handle));
        }
    }

    public function testAPrivateFeedThatNobodyFollowsIsErasedWithItsArticlesAndTheirContents(): void
    {
        $articles = self::addArticles(self::LETTERS, count: 2, from: '2026-11-20 10:00');
        self::service(ArticleBodies::class)->writeContents(self::key(self::LETTERS), [[$articles[0], '<p>Letter</p>']]);
        self::follow(FakeAtProtoNetwork::ALICE_DID, self::LETTERS, Place::Space);
        self::follow(FakeAtProtoNetwork::ALICE_DID, feed: null, place: Place::Space);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([], self::feeds());
        static::assertSame(0, (int) self::service(Connection::class)->fetchOne('SELECT count(*) FROM article'));
        static::assertNull(self::service(ArticleBodies::class)->read(self::key(self::LETTERS), $articles[0])->content);
        static::assertSame([], glob(self::articlesDirectory() . '/' . self::key(self::LETTERS) . '*'));
    }

    public function testAPrivateFeedThatAnotherAccountFollowsInPublicStays(): void
    {
        self::addArticles(self::LETTERS, count: 1, from: '2026-11-20 10:00');
        self::follow(FakeAtProtoNetwork::ALICE_DID, self::LETTERS, Place::Space);
        self::follow(FakeAtProtoNetwork::BOB_DID, self::LETTERS, Place::Repository);
        self::follow(FakeAtProtoNetwork::ALICE_DID, feed: null, place: Place::Space);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([self::LETTERS], self::feeds());
        static::assertSame(1, (int) self::service(Connection::class)->fetchOne('SELECT count(*) FROM article'));
    }

    public function testAPublicFeedKeepsItsHistoryWithoutReaders(): void
    {
        self::addArticles(self::BLOG, count: 1, from: '2026-11-20 10:00');
        self::follow(FakeAtProtoNetwork::ALICE_DID, self::BLOG, Place::Repository);
        self::follow(FakeAtProtoNetwork::ALICE_DID, feed: null, place: Place::Repository);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([self::BLOG], self::feeds());
    }

    /**
     * The account follows this feed alone, in this place, or no feed.
     */
    private static function follow(string $did, ?string $feed, Place $place): void
    {
        $address = null === $feed ? null : self::feedAddress($feed);
        self::service(AccountFeedRepository::class)
            ->follow(
                Did::fromString($did),
                null === $address
                    ? []
                    : [new Subscription(
                        $address,
                        null,
                        null,
                        new \DateTimeImmutable(),
                        Copies::one($place, $address->recordKey()),
                    )],
                self::EVERY_PLACE,
                new \DateTimeImmutable(),
            );
    }

    /**
     * @return list<string>
     */
    private static function feeds(): array
    {
        /** @var list<string> */
        return self::service(Connection::class)->fetchFirstColumn('SELECT url FROM feed ORDER BY url');
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }

    private static function articlesDirectory(): string
    {
        $directory = \is_string($_SERVER['ARTICLES_DIR'] ?? null) ? $_SERVER['ARTICLES_DIR'] : '';
        foreach (['kernel.project_dir', 'kernel.environment'] as $parameter) {
            $value = self::getContainer()->getParameter($parameter);
            $directory = str_replace("%{$parameter}%", \is_string($value) ? $value : '', $directory);
        }

        return $directory;
    }
}
