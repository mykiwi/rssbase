<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Import;

use App\AtProto\Identity\Did;
use App\AtProto\JsonObject;
use App\AtProto\Repo\Record;
use App\Subscription\Import\SkyreaderSelection;
use App\Subscription\Subscription;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SkyreaderSelectionTest extends TestCase
{
    private const string DID = 'did:plc:alice234567abcdefghijklm';

    #[TestWith([null])]
    #[TestWith(['rss'])]
    public function testAnRssSourceOfSkyreaderIsImported(?string $sourceType): void
    {
        $subscriptions = self::select([[
            'feedUrl' => 'https://a.example/feed',
            'siteUrl' => 'https://a.example/',
            'title' => 'A',
            'createdAt' => '2026-11-20T10:00:00.000Z',
            ...(null === $sourceType ? [] : ['sourceType' => $sourceType]),
        ]]);

        static::assertCount(1, $subscriptions);
        static::assertSame('https://a.example/feed', $subscriptions[0]->feed->value);
        static::assertSame('https://a.example/', $subscriptions[0]->siteUrl);
        static::assertSame('2026-11-20T10:00:00+00:00', $subscriptions[0]->createdAt->format(\DATE_ATOM));
        static::assertSame([$subscriptions[0]->key()], $subscriptions[0]->recordKeys);
    }

    #[TestWith(['atproto.shares'])]
    #[TestWith(['atproto.documents'])]
    #[TestWith(['atproto.collection'])]
    public function testASourceOfSkyreaderThatIsNotAFeedIsLeftOut(string $sourceType): void
    {
        static::assertSame(
            [],
            self::select([[
                'feedUrl' => 'https://a.example/feed',
                'sourceType' => $sourceType,
                'createdAt' => '2026-11-20T10:00:00Z',
            ]]),
        );
    }

    public function testTheTitleChosenInSkyreaderComesFirst(): void
    {
        $subscriptions = self::select([
            [
                'feedUrl' => 'https://a.example/feed',
                'customTitle' => ' Mine ',
                'title' => 'Theirs',
                'createdAt' => '2026-11-20T10:00:00Z',
            ],
            ['feedUrl' => 'https://b.example/feed', 'title' => 'Theirs', 'createdAt' => '2026-11-20T10:00:00Z'],
            ['feedUrl' => 'https://c.example/feed', 'createdAt' => '2026-11-20T10:00:00Z'],
        ]);

        static::assertSame(
            ['Mine', 'Theirs', 'https://c.example/feed'],
            array_map(
                static fn(Subscription $subscription): string => $subscription->displayTitle(),
                self::byFeed($subscriptions),
            ),
        );
    }

    public function testAFeedThatSkyreaderFollowsTwiceIsImportedOnceAtTheOldestDate(): void
    {
        $subscriptions = self::select([
            ['feedUrl' => 'https://a.example/feed/', 'createdAt' => '2026-11-22T10:00:00Z'],
            ['feedUrl' => 'http://a.example/feed', 'createdAt' => '2026-11-20T10:00:00Z'],
        ]);

        static::assertCount(1, $subscriptions);
        static::assertSame('2026-11-20T10:00:00+00:00', $subscriptions[0]->createdAt->format(\DATE_ATOM));
    }

    public function testARecordWithoutReadableDateIsImportedAtTheDateOfTheImport(): void
    {
        $subscriptions = self::select([['feedUrl' => 'https://a.example/feed', 'createdAt' => 'yesterday']]);

        static::assertSame('2026-11-24T18:00:00+00:00', $subscriptions[0]->createdAt->format(\DATE_ATOM));
    }

    /**
     * @param array<string, mixed> $value
     */
    #[TestWith([['createdAt' => '2026-11-20T10:00:00Z']])]
    #[TestWith([['feedUrl' => 'javascript:alert(1)', 'createdAt' => '2026-11-20T10:00:00Z']])]
    #[TestWith([['feedUrl' => 'https://reader:secret@a.example/feed', 'createdAt' => '2026-11-20T10:00:00Z']])]
    public function testARecordWithoutTheAddressOfAFeedIsLeftOut(array $value): void
    {
        static::assertSame([], self::select([$value]));
    }

    /**
     * @param list<array<string, mixed>> $values
     *
     * @return list<Subscription>
     */
    private static function select(array $values): array
    {
        $records = [];
        foreach ($values as $number => $value) {
            $records[] = Record::fromAnswer(
                new JsonObject([
                    'uri' => 'at://' . self::DID . '/' . SkyreaderSelection::COLLECTION . "/3m6tid22222{$number}2",
                    'value' => ['$type' => SkyreaderSelection::COLLECTION, ...$value],
                ]),
                Did::fromString(self::DID),
                SkyreaderSelection::COLLECTION,
            ) ?? throw new \LogicException('Not a record.');
        }

        return SkyreaderSelection::subscriptionsOf($records, new \DateTimeImmutable('2026-11-24T18:00:00Z'));
    }

    /**
     * @param list<Subscription> $subscriptions
     *
     * @return list<Subscription> by address, as the batches of an import follow the record keys
     */
    private static function byFeed(array $subscriptions): array
    {
        usort($subscriptions, static fn(Subscription $a, Subscription $b): int => $a->feed->value <=> $b->feed->value);

        return $subscriptions;
    }
}
