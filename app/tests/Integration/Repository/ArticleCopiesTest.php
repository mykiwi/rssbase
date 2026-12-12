<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ReadState;
use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Repository\AccountArticleRepository;
use App\Repository\AccountFeedRows;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The copies of an article that arrive with the readings make one line (App\Repository\ArticleCopies).
 */
final class ArticleCopiesTest extends KernelTestCase
{
    use KeepsCopies;

    private const array POST = [
        'guid' => 'post',
        'title' => 'Post',
        'link' => 'https://blog.fake.test/post?utm_source=rss',
        'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
    ];

    public function testTheOriginalThatArrivesAfterARelayTakesTheLineWithTheStateOfTheArticle(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::NEWS => []]);
        $this->publish(self::NEWS, [self::relay('hn', 'http://blog.fake.test/post', 'Tue, 24 Nov 2026 09:00:00 GMT')]);
        static::assertSame(['On hn' => ['unread', 0]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::service(AccountArticleRepository::class)
            ->shelve(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                [self::idOf('On hn')],
                Shelf::Favorites,
                $this->clock->now(),
            );

        $this->publish(self::BLOG, [self::POST]);

        static::assertSame(['Post' => ['unread', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(
            1,
            (int) self::service(Connection::class)
                ->fetchOne('SELECT COUNT(*) FROM account_article WHERE favorite_at IS NOT NULL'),
        );
        self::assertCopiesHold();
    }

    public function testARelayThatArrivesAfterTheReadingArrivesReadButNotForAnotherAccount(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::NEWS => []]);
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::NEWS => []]);
        $this->publish(self::BLOG, [self::POST]);
        self::service(ReadState::class)->open(Did::fromString(FakeAtProtoNetwork::ALICE_DID), self::idOf('Post'));

        $this->publish(self::NEWS, [self::relay(
            'hn',
            'https://blog.fake.test/post/',
            'Tue, 24 Nov 2026 09:00:00 GMT',
        )]);

        static::assertSame(['Post' => ['read', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(['On hn' => ['unread', 0]], self::lines(FakeAtProtoNetwork::BOB_DID));
        self::assertCopiesHold();
    }

    public function testTwoOriginalsShowTheFirstAndRelaysTheMostRecentAndARepublishedLinkCountsOnce(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::BLOG => [], self::RUBRIC => []]);
        $this->follow(FakeAtProtoNetwork::BOB_DID, [self::NEWS => [], self::CHANNEL => ['aggregator']]);

        $this->publish(self::RUBRIC, [[...self::POST, 'title' => 'Post in the rubric']]);
        $this->publish(self::BLOG, [self::POST]);
        $this->publish(self::NEWS, [
            self::relay('hn', 'https://blog.fake.test/post', 'Tue, 24 Nov 2026 09:00:00 GMT'),
            self::relay('hn again', 'https://blog.fake.test/post#comments', 'Tue, 24 Nov 2026 10:00:00 GMT'),
        ]);
        $this->publish(self::CHANNEL, [
            [
                'guid' => '5',
                'title' => 'Message',
                'link' => 'https://channel.fake.test/5',
                'pubDate' => 'Wed, 25 Nov 2026 09:00:00 GMT',
                'description' => '<p>Read <a href="https://blog.fake.test/post">this</a></p>',
            ],
        ]);

        static::assertSame(['Post in the rubric' => ['unread', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(['Message' => ['unread', 2]], self::lines(FakeAtProtoNetwork::BOB_DID));
        self::assertCopiesHold();
    }

    /**
     * An imported feed skips the articles of its first reading, which still join the lines of their article.
     */
    public function testTheOriginalOfAFeedImportedBeforeItsFirstReadingTakesTheLineOfItsRelay(): void
    {
        $this->follow(FakeAtProtoNetwork::ALICE_DID, [self::NEWS => []]);
        $this->publish(self::NEWS, [self::relay('hn', 'http://blog.fake.test/post', 'Tue, 24 Nov 2026 09:00:00 GMT')]);
        $blog = self::address(self::BLOG);
        self::service(AccountFeedRows::class)
            ->addImported(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                [new Subscription(
                    $blog,
                    null,
                    null,
                    $this->clock->now(),
                    Copies::one(Place::Repository, $blog->recordKey()),
                )],
                $this->clock->now(),
            );

        $this->publish(self::BLOG, [self::POST]);

        static::assertSame(['Post' => ['unread', 1]], self::lines(FakeAtProtoNetwork::ALICE_DID));
        self::assertCopiesHold();
    }

    /**
     * @return array<string, string>
     */
    private static function relay(string $name, string $link, string $date): array
    {
        return ['guid' => $name, 'title' => "On {$name}", 'link' => $link, 'pubDate' => $date];
    }

    private static function idOf(string $title): Uuid
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article WHERE title = ?', [$title]);

        return Uuid::fromBinary(\is_string($id) ? $id : throw new \LogicException("No article {$title}."));
    }
}
