<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ReadState;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Repository\AccountArticleRepository;
use App\Repository\AccountFeedRows;
use App\Repository\FeedRepository;
use App\Repository\ReceivedArticles;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\ReceivedFeed;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The articles that an account received in the last 30 days, in total and by feed, as the readings of the worker leave
 * the read state (rules 1 to 4 of the pitch of the story 018).
 */
final class ReceivedArticlesTest extends KernelTestCase
{
    use KeepsCopies;

    public function testUnreadAndReadArticlesOfThe30DaysCountButNeitherAnOlderOneNorOneFromBeforeTheSubscription(): void
    {
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::BLOG => []]);
        $this->publish(self::BLOG, [
            self::item('Earliest', 'Mon, 09 Nov 2026 09:00:00 GMT'),
            self::item('Earlier', 'Tue, 10 Nov 2026 09:00:00 GMT'),
        ]);
        $this->publish(self::BLOG, [self::item('Later', 'Thu, 12 Nov 2026 09:00:00 GMT')]);
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => []]);
        self::service(AccountArticleRepository::class)
            ->shelve(self::alice(), [self::idOf('Earlier')], Shelf::Favorites, $this->clock->now());
        self::service(ReadState::class)->open(self::alice(), self::idOf('Earliest'));

        $this->publish(self::BLOG, [
            self::item('Read', 'Mon, 23 Nov 2026 09:00:00 GMT'),
            self::item('Old', 'Tue, 20 Oct 2026 09:00:00 GMT'),
        ]);
        self::service(ReadState::class)->markRead(self::alice(), [self::idOf('Read')]);

        static::assertSame(2, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));
        static::assertSame(
            [['https://blog.fake.test/', 2, 1]],
            self::counts(self::service(ReceivedArticles::class)->topFeeds(self::alice(), $this->since(), 10)),
        );
    }

    public function testAnArticleFromBeforeTheSubscriptionThatTheReaderOpenedCountsOnceANewCopyOfItArrives(): void
    {
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::BLOG => []]);
        $this->publish(self::BLOG, [self::item('Earliest', 'Mon, 09 Nov 2026 09:00:00 GMT')]);
        $this->publish(self::BLOG, [self::item('Later', 'Thu, 12 Nov 2026 09:00:00 GMT')]);
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::NEWS => []]);
        self::service(ReadState::class)->open(self::alice(), self::idOf('Earliest'));
        static::assertSame(1, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));

        $this->publish(self::NEWS, [[
            'guid' => 'hn',
            'title' => 'On hn',
            'link' => 'https://blog.fake.test/earliest',
            'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        ]]);

        static::assertSame(2, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));
        static::assertSame(
            [
                ['https://blog.fake.test/', 2, 1],
                ['https://news.fake.test/', 1, 1],
            ],
            self::counts(self::service(ReceivedArticles::class)->topFeeds(self::alice(), $this->since(), 10)),
        );
    }

    public function testAnArticleOfTwoFeedsCountsOnceInTheTotalAndOnceInEachFeedUntilItsPageIsMarkedRead(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::NEWS => []]);
        $this->publish(self::BLOG, [self::item('Post', 'Mon, 23 Nov 2026 09:00:00 GMT')]);
        $this->publish(self::NEWS, [[
            'guid' => 'hn',
            'title' => 'On hn',
            'link' => 'https://blog.fake.test/post',
            'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        ]]);
        static::assertSame(1, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));
        static::assertSame(
            [
                ['https://blog.fake.test/', 1, 0],
                ['https://news.fake.test/', 1, 0],
            ],
            self::counts(self::service(ReceivedArticles::class)->topFeeds(self::alice(), $this->since(), 10)),
        );

        self::service(ReadState::class)->markRead(self::alice(), [self::idOf('On hn')]);

        static::assertSame(1, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));
        static::assertSame(
            [
                ['https://blog.fake.test/', 1, 1],
                ['https://news.fake.test/', 1, 1],
            ],
            self::counts(self::service(ReceivedArticles::class)->topFeeds(self::alice(), $this->since(), 10)),
        );
    }

    public function testTheArticlesOfAnOldAddressCountUnderTheFeedThatReplacedItAndThoseOfAFeedLeftNoMore(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::RUBRIC => [], self::NEWS => []]);
        $this->publish(self::RUBRIC, [self::item('In the rubric', 'Mon, 23 Nov 2026 09:00:00 GMT')]);
        $this->publish(self::NEWS, [[
            'guid' => 'elsewhere',
            'title' => 'Elsewhere',
            'link' => 'https://elsewhere.fake.test/1',
            'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        ]]);
        self::service(FeedRepository::class)->addMissing([self::address(self::BLOG)], $this->clock->now());
        self::service(AccountFeedRows::class)
            ->moved(
                self::alice(),
                self::subscription(self::RUBRIC),
                self::subscription(self::BLOG),
                $this->clock->now(),
            );
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => []]);

        static::assertSame(1, self::service(ReceivedArticles::class)->countOf(self::alice(), $this->since()));
        static::assertSame(
            [[self::BLOG, 1, 0]],
            self::counts(self::service(ReceivedArticles::class)->topFeeds(self::alice(), $this->since(), 10)),
        );
    }

    private function since(): \DateTimeImmutable
    {
        return $this->clock->now()->modify('-30 days');
    }

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }

    /**
     * @return array<string, string>
     */
    private static function item(string $title, string $date): array
    {
        return [
            'guid' => $title,
            'title' => $title,
            'link' => 'https://blog.fake.test/' . strtolower(str_replace(' ', replace: '-', subject: $title)),
            'pubDate' => $date,
        ];
    }

    private static function subscription(string $feed): Subscription
    {
        $address = self::address($feed);

        return new Subscription(
            $address,
            null,
            null,
            new \DateTimeImmutable('2026-10-01'),
            Copies::one(Place::Repository, $address->recordKey()),
        );
    }

    private static function idOf(string $title): Uuid
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article WHERE title = ?', [$title]);

        return Uuid::fromBinary(\is_string($id) ? $id : throw new \LogicException("No article {$title}."));
    }

    /**
     * @param list<ReceivedFeed> $feeds
     *
     * @return list<array{string, int, int}> the title, the articles received and those read of each feed
     */
    private static function counts(array $feeds): array
    {
        return array_map(static fn(ReceivedFeed $feed): array => [$feed->title, $feed->received, $feed->read], $feeds);
    }
}
