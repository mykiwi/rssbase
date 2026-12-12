<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\Feed\Refresh\ForgottenFeeds;
use App\Repository\AccountFeedRows;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The copies of an article follow the feeds of the index of the account (App\Repository\ArticleCopies).
 */
final class ArticleCopiesIndexTest extends KernelTestCase
{
    use KeepsCopies {
        setUp as setUpTheFeeds;
    }

    private const string ATOM = 'https://blog.fake.test/atom.xml';

    protected function setUp(): void
    {
        $this->setUpTheFeeds();
        // Bob reads the blog, which publishes the post, and two other posts that no relay links to.
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::BLOG => []]);
        $this->publish(self::BLOG, [
            [
                'guid' => 'post',
                'title' => 'Post',
                'link' => 'https://blog.fake.test/post',
                'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
            ],
            [
                'guid' => 'alone',
                'title' => 'Alone',
                'link' => 'https://blog.fake.test/alone',
                'pubDate' => 'Mon, 23 Nov 2026 08:00:00 GMT',
            ],
        ]);
        // The blog no longer publishes them when Alice subscribes: none becomes unread for her.
        self::service(Connection::class)->executeStatement('UPDATE feed SET entry_count = 0');
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => []]);
        $this->publish(self::NEWS, [
            [
                'guid' => 'hn',
                'title' => 'On hn',
                'link' => 'https://blog.fake.test/post',
                'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
            ],
        ]);
    }

    public function testAFeedThatEntersShowsItsOriginalOnTheLineAndOneThatLeavesGivesItBack(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => [], self::BLOG => []]);

        static::assertSame(['Post' => ['unread', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::assertCopiesHold();

        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => []]);

        static::assertSame(['On hn' => ['unread', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(
            ['Alone' => ['unread', 0], 'Post' => ['unread', 0]],
            self::lines(FakeAtProtoNetwork::BOB_DID),
        );
        self::assertCopiesHold();
    }

    public function testTheArticlesOfAnOldAddressStayCopiesUnderTheNewFeed(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => [], self::BLOG => []]);
        $old = new Subscription(
            self::address(self::BLOG),
            null,
            null,
            $this->clock->now(),
            Copies::one(Place::Repository, self::address(self::BLOG)->recordKey()),
        );
        $moved = new Subscription(
            self::address(self::ATOM),
            null,
            null,
            $this->clock->now(),
            Copies::one(Place::Repository, self::address(self::ATOM)->recordKey()),
        );

        self::service(AccountFeedRows::class)
            ->moved(Did::fromString(FakeAtProtoNetwork::ALICE_DID), $old, $moved, $this->clock->now());

        static::assertSame(['Post' => ['unread', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::assertCopiesHold();
    }

    public function testTheErasureOfAForgottenFeedLeavesTheRowsThatHaveAnotherCopy(): void
    {
        $this->follow(FakeAtProtoNetwork::BOB_DID, []);
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => [], self::BLOG => []], Place::Space);
        self::service(Connection::class)->executeStatement('UPDATE account_article SET unread = 1 WHERE unread = 0');
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => []], Place::Space);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame(['On hn' => ['unread', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(
            ['On hn'],
            self::service(Connection::class)
                ->fetchFirstColumn(
                    'SELECT article.title FROM account_article JOIN article ON article.article_id = account_article.article_id',
                ),
        );
        self::assertCopiesHold();
    }
}
