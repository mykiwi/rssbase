<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\Repository\AccountFeedRows;
use App\Repository\UnreadArticleRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A copy whose key changes takes the state of its article along (App\Repository\ArticleCopies).
 */
final class ArticleCopiesKeyTest extends KernelTestCase
{
    use KeepsCopies;

    private const array MESSAGE = [
        'guid' => '5',
        'title' => 'Message',
        'link' => 'https://channel.fake.test/5',
        'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        'description' => '<p>Read <a href="https://blog.fake.test/post">this</a></p>',
    ];

    public function testTheCategoryAggregatorJoinsTheRelaysToTheirArticleAndItsRemovalGivesThemItsState(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::CHANNEL => []]);
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::CHANNEL => []]);
        $this->publish(self::BLOG, [
            [
                'guid' => 'post',
                'title' => 'Post',
                'link' => 'https://blog.fake.test/post',
                'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
            ],
        ]);
        $this->publish(self::CHANNEL, [self::MESSAGE]);
        self::service(ReadState::class)->open(Did::fromString(FakeAtProtoNetwork::ALICE_DID), self::idOf('Message'));
        static::assertSame(
            ['Message' => ['read', 0], 'Post' => ['unread', 0]],
            self::lines(FakeAtProtoNetwork::ALICE_DID),
        );

        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::CHANNEL => ['Aggregator']]);

        static::assertSame(['Post' => ['read', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::assertCopiesHold();

        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::CHANNEL => []]);

        static::assertSame(
            ['Message' => ['read', 0], 'Post' => ['read', 0]],
            self::lines(FakeAtProtoNetwork::ALICE_DID),
        );
        static::assertSame(['Message' => ['unread', 0]], self::lines(FakeAtProtoNetwork::BOB_DID));
        self::assertCopiesHold();
    }

    public function testAnEntryThatLeadsElsewhereTakesItsStateToItsNewArticle(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::NEWS => []]);
        $this->publish(self::BLOG, [
            [
                'guid' => 'post',
                'title' => 'Post',
                'link' => 'https://blog.fake.test/post',
                'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
            ],
        ]);
        $relay = [
            'guid' => 'hn',
            'title' => 'On hn',
            'link' => 'https://blog.fake.test/post',
            'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
        ];
        $this->publish(self::NEWS, [$relay]);
        self::service(ReadState::class)->open(Did::fromString(FakeAtProtoNetwork::ALICE_DID), self::idOf('Post'));

        $this->publish(self::NEWS, [[...$relay, 'link' => 'https://blog.fake.test/other']]);

        static::assertSame(['On hn' => ['read', 0], 'Post' => ['read', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::assertCopiesHold();
    }

    /**
     * The line of the relayed post, under the key of the post, comes back with the channel: the message takes its own
     * key and the state of the article, once.
     */
    public function testAChannelFollowedAgainOutOfAggregatorGivesItsMessageItsOwnKeyAndItsState(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::CHANNEL => ['aggregator']]);
        $this->publish(self::CHANNEL, [self::MESSAGE]);
        self::service(ReadState::class)->open(Did::fromString(FakeAtProtoNetwork::ALICE_DID), self::idOf('Message'));
        $this->follow(FakeAtProtoNetwork::ALICE_DID, []);

        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::CHANNEL => []]);

        static::assertSame(['Message' => ['read', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(0, self::service(UnreadArticleRepository::class)
            ->countOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID), 1000));
        self::assertCopiesHold();
    }

    public function testAChannelMovedToAnAddressOutOfAggregatorGivesItsMessageItsOwnKeyAndItsState(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::CHANNEL => ['aggregator']]);
        $this->publish(self::CHANNEL, [self::MESSAGE]);
        self::service(ReadState::class)->open(Did::fromString(FakeAtProtoNetwork::ALICE_DID), self::idOf('Message'));
        /** @param list<string> $categories */
        $subscription = fn(string $feed, array $categories): Subscription => new Subscription(
            self::address($feed),
            null,
            null,
            $this->clock->now(),
            Copies::one(Place::Repository, self::address($feed)->recordKey()),
            categories: Categories::of($categories),
        );

        self::service(AccountFeedRows::class)
            ->moved(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                $subscription(self::CHANNEL, ['aggregator']),
                $subscription('https://channel.fake.test/atom', []),
                $this->clock->now(),
            );

        static::assertSame(['Message' => ['read', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(0, self::service(UnreadArticleRepository::class)
            ->countOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID), 1000));
        self::assertCopiesHold();
    }

    private static function idOf(string $title): Uuid
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article WHERE title = ?', [$title]);

        return Uuid::fromBinary(\is_string($id) ? $id : throw new \LogicException("No article {$title}."));
    }
}
