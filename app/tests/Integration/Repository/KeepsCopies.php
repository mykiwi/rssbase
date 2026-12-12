<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Feed\Refresh\RefreshFeeds;
use App\Feed\Refresh\RefreshFeedsHandler;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\ArticleCopy;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * A blog, a news site whose entries lead to its posts as those of Hacker News do, and a channel whose messages relay
 * them as those of Telegram do, read by the handler of the worker. After each event, the rows of the read state must
 * be those that a computation from scratch would give (assertCopiesHold()).
 *
 * @require-extends KernelTestCase
 */
trait KeepsCopies
{
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const string RUBRIC = 'https://blog.fake.test/rubric.xml';
    private const string NEWS = 'https://news.fake.test/rss';
    private const string CHANNEL = 'https://channel.fake.test/rss';

    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        self::resetTheReading();
        foreach ([
            FakeAtProtoNetwork::ALICE => FakeAtProtoNetwork::ALICE_DID,
            FakeAtProtoNetwork::BOB => FakeAtProtoNetwork::BOB_DID,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin(Did::fromString($did), Handle::fromString($handle));
        }
    }

    /**
     * The account follows these feeds alone, as its last visit found them.
     *
     * @param array<string, list<string>> $feeds the categories of each feed, by address
     */
    private function follow(string $did, array $feeds, Place $place = Place::Repository): void
    {
        $subscriptions = [];
        foreach ($feeds as $feed => $categories) {
            $address = self::address($feed);
            $subscriptions[] = new Subscription(
                $address,
                null,
                null,
                $this->clock->now(),
                Copies::one($place, $address->recordKey()),
                categories: Categories::of($categories),
            );
        }

        self::service(AccountFeedRepository::class)
            ->follow(Did::fromString($did), $subscriptions, [$place], $this->clock->now());
    }

    /**
     * The feed publishes these entries, which the worker reads an hour later.
     *
     * @param list<array<string, string>> $items
     */
    private function publish(string $feed, array $items): void
    {
        $site = match ($feed) {
            self::NEWS => 'https://news.fake.test/',
            self::CHANNEL => 'https://channel.fake.test/',
            default => 'https://blog.fake.test/',
        };
        FakeWeb::feed($feed, title: $site, items: $items, site: $site);
        $this->clock->sleep(3601);
        self::service(RefreshFeedsHandler::class)(new RefreshFeeds([self::address($feed)->recordKey()]));
    }

    /**
     * @return array<string, array{string, int}> the state and the other copies of each line of the account whose copy
     *                                            shown is in a feed that it follows, by the title of that copy
     */
    private static function lines(string $did): array
    {
        $followed = ArticleCopy::followedFeed('account.account_id', 'article.feed_id');
        /** @var list<array{string, string, int}> $rows */
        $rows = self::service(Connection::class)->fetchAllNumeric(<<<SQL
            SELECT article.title,
                CASE WHEN account_article.unread = 1 THEN 'unread'
                    WHEN account_article.read_at IS NOT NULL THEN 'read' ELSE 'earlier' END,
                account_article.other_copies
            FROM account
            JOIN account_article ON account_article.account_id = account.account_id
            JOIN article ON article.article_id = account_article.article_id
            JOIN account_feed ON account_feed.account_id = account.account_id AND account_feed.feed_id = {$followed}
            WHERE account.did = ?
            ORDER BY article.title
            SQL, [$did]);

        $lines = [];
        foreach ($rows as [$title, $state, $others]) {
            $lines[$title] = [$state, $others];
        }

        return $lines;
    }

    /**
     * Each row shows the copy that a computation from scratch shows, with as many other copies and the same feeds, and
     * no row shows a followed article whose key for the account is another one.
     */
    private static function assertCopiesHold(): void
    {
        $connection = self::service(Connection::class);
        $connection->beginTransaction();
        $changed = $connection->executeStatement(ArticleCopy::showStatement(
            'SELECT account_article_id, account_id, address_key FROM account_article',
        ));
        $connection->rollBack();
        static::assertSame(0, $changed, 'Rows of account_article show other copies than a computation from scratch.');

        $followed = ArticleCopy::followedFeed('account_article.account_id', 'article.feed_id');
        $key = ArticleCopy::key('article', 'account_article.account_id', 'account_feed.feed_id');
        static::assertSame(0, (int) $connection->fetchOne(<<<SQL
            SELECT COUNT(*) FROM account_article
            JOIN article ON article.article_id = account_article.article_id
            JOIN account_feed ON account_feed.account_id = account_article.account_id
                AND account_feed.feed_id = {$followed}
            WHERE {$key} IS NOT account_article.address_key
            SQL), 'A row shows a followed article whose key is another one.');
    }

    private static function address(string $feed): FeedAddress
    {
        return FeedAddress::tryFrom($feed) ?? throw new \LogicException("{$feed} is no address.");
    }
}
