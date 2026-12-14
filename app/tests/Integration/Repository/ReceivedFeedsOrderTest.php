<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Repository\ReceivedArticles;
use App\Subscription\ReceivedFeed;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * "Overview" shows the feeds that brought the most articles, then by title, 10 at most (rule 7 of the pitch of the
 * story 018).
 */
final class ReceivedFeedsOrderTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    public function testTheFeedsComeByArticlesReceivedThenByTitleTenAtMostWithoutTheFeedsThatBroughtNone(): void
    {
        self::resetTheReading();
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)->recordLogin($alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        $counts = [
            'Kiwi' => 1,
            'banana' => 3,
            'Cherry' => 2,
            'Apple' => 3,
            'Date' => 1,
            'Fig' => 1,
            'Grape' => 2,
            'Lemon' => 1,
            'Lime' => 1,
            'Mango' => 1,
            'Melon' => 1,
            'Nothing' => 0,
        ];
        $feeds = [];
        foreach (array_keys($counts) as $title) {
            $feeds['https://' . strtolower($title) . '.fake.test/feed.xml'] = $title;
        }
        self::followInTheIndex(FakeAtProtoNetwork::ALICE_DID, $feeds);
        $banana = [];
        foreach ($feeds as $feed => $title) {
            $articles = self::addArticles($feed, $counts[$title], from: '2026-11-20 10:00', prefix: $title);
            $banana = 'banana' === $title ? $articles : $banana;
        }
        self::service(ReadState::class)->markRead($alice, [$banana[0]]);

        static::assertSame(
            [
                ['Apple', 3, 0],
                ['banana', 3, 1],
                ['Cherry', 2, 0],
                ['Grape', 2, 0],
                ['Date', 1, 0],
                ['Fig', 1, 0],
                ['Kiwi', 1, 0],
                ['Lemon', 1, 0],
                ['Lime', 1, 0],
                ['Mango', 1, 0],
            ],
            array_map(
                static fn(ReceivedFeed $feed): array => [$feed->title, $feed->received, $feed->read],
                self::service(ReceivedArticles::class)->topFeeds($alice, new \DateTimeImmutable('2026-11-01'), 10),
            ),
        );
        static::assertSame(
            ['Apple', 'banana', 'Cherry', 'Grape', 'Date', 'Fig', 'Kiwi', 'Lemon', 'Lime', 'Mango', 'Melon'],
            array_map(
                static fn(ReceivedFeed $feed): string => $feed->title,
                self::service(ReceivedArticles::class)->topFeeds($alice, new \DateTimeImmutable('2026-11-01'), 20),
            ),
        );
    }
}
