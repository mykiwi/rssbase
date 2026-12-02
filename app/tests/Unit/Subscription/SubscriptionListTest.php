<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\JsonObject;
use App\AtProto\Repo\Record;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\SubscriptionList;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SubscriptionListTest extends TestCase
{
    private const string DID = 'did:plc:alice234567abcdefghijklm';

    public function testTheMostRecentSubscriptionComesFirst(): void
    {
        $list = SubscriptionList::of([
            self::record('a', ['feedUrl' => 'https://a.example/feed', 'createdAt' => '2026-11-20T10:00:00.000Z']),
            self::record('b', ['feedUrl' => 'https://b.example/feed', 'createdAt' => '2026-11-22T10:00:00Z']),
            self::record('c', ['feedUrl' => 'https://c.example/feed', 'createdAt' => '2026-11-21T12:00:00+02:00']),
        ]);

        static::assertSame(
            ['https://b.example/feed', 'https://c.example/feed', 'https://a.example/feed'],
            array_map(static fn(Subscription $subscription): string => $subscription->feed->value, $list),
        );
    }

    public function testTwoRecordsOfOneFeedMakeOneLineWithTheOldestDate(): void
    {
        $list = SubscriptionList::of([
            self::record('3m6tid2222222', [
                'feedUrl' => 'http://a.example/feed/',
                'createdAt' => '2026-11-22T10:00:00Z',
                'title' => 'New',
            ]),
            self::record('other', ['feedUrl' => 'https://a.example/feed', 'createdAt' => '2026-11-20T10:00:00Z']),
        ]);

        static::assertCount(1, $list);
        static::assertSame('2026-11-20T10:00:00+00:00', $list[0]->createdAt->format(\DATE_ATOM));
        static::assertSame('New', $list[0]->title);
        static::assertSame(['other', '3m6tid2222222'], $list[0]->copies->keysIn(Place::Repository));
    }

    public function testAFeedWithoutTitleShowsItsAddress(): void
    {
        $list = SubscriptionList::of([
            self::record('a', ['feedUrl' => 'https://a.example/feed', 'createdAt' => '2026-11-20T10:00:00Z']),
        ]);

        static::assertSame('https://a.example/feed', $list[0]->displayTitle());
        static::assertSame('https://a.example/feed', $list[0]->link());
    }

    public function testTheLineLinksToTheSiteOfTheFeed(): void
    {
        $list = SubscriptionList::of([self::record('a', [
            'feedUrl' => 'https://a.example/feed',
            'siteUrl' => 'https://a.example/',
            'title' => 'A',
            'createdAt' => '2026-11-20T10:00:00Z',
        ])]);

        static::assertSame('https://a.example/', $list[0]->link());
    }

    /**
     * @param array<string, mixed> $value
     */
    #[TestWith([['createdAt' => '2026-11-20T10:00:00Z']])]
    #[TestWith([['feedUrl' => 'https://a.example/feed']])]
    #[TestWith([['feedUrl' => 'https://a.example/feed', 'createdAt' => 'now']])]
    #[TestWith([['feedUrl' => 'https://a.example/feed', 'createdAt' => '2026-11-20']])]
    #[TestWith([['feedUrl' => 'javascript:alert(1)', 'createdAt' => '2026-11-20T10:00:00Z']])]
    #[TestWith([['feedUrl' => ['https://a.example/feed'], 'createdAt' => '2026-11-20T10:00:00Z']])]
    public function testARecordThatTheLexiconDoesNotAllowIsLeftOut(array $value): void
    {
        static::assertSame([], SubscriptionList::of([self::record('a', $value)]));
    }

    public function testASiteThatIsNotAWebAddressIsLeftOut(): void
    {
        $list = SubscriptionList::of([self::record('a', [
            'feedUrl' => 'https://a.example/feed',
            'siteUrl' => 'javascript:alert(1)',
            'createdAt' => '2026-11-20T10:00:00Z',
        ])]);

        static::assertNull($list[0]->siteUrl);
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function record(string $key, array $value): Record
    {
        return (
            Record::fromAnswer(
                new JsonObject([
                    'uri' => 'at://' . self::DID . '/' . Subscription::COLLECTION . "/{$key}",
                    'value' => ['$type' => Subscription::COLLECTION, ...$value],
                ]),
                Did::fromString(self::DID),
                Subscription::COLLECTION,
            ) ?? throw new \LogicException('Not a record.')
        );
    }
}
