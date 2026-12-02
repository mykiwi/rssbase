<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\FeedRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AccountFeedRepositoryTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    public function testAnIndexOfMoreFeedsThanOneStatementWritesIsComplete(): void
    {
        self::resetTheReading();
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)->recordLogin($alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        $count = FeedRepository::ROWS_PER_STATEMENT + 1;
        $subscriptions = array_map(
            static function (int $number): Subscription {
                $feed = FeedAddress::tryFrom("https://feeds.fake.test/{$number}.xml") ?? throw new \LogicException();

                return new Subscription(
                    $feed,
                    "Feed {$number}",
                    null,
                    new \DateTimeImmutable('2026-11-01'),
                    Copies::one(Place::Repository, $feed->recordKey()),
                );
            },
            range(start: 1, end: $count),
        );

        self::service(AccountFeedRepository::class)
            ->follow($alice, $subscriptions, [Place::Repository], new \DateTimeImmutable());

        $index = self::service(Connection::class)->fetchAllNumeric(<<<'SQL'
            SELECT feed.url, account_feed.title FROM account_feed JOIN feed ON feed.feed_id = account_feed.feed_id
            ORDER BY feed.feed_id
            SQL);
        static::assertCount($count, $index);
        static::assertSame(['https://feeds.fake.test/1.xml', 'Feed 1'], $index[0]);
        static::assertSame(["https://feeds.fake.test/{$count}.xml", "Feed {$count}"], $index[$count - 1]);
    }
}
