<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\Subscription\Import\SkyreaderSelection;

/**
 * The subscriptions that Skyreader wrote in the repository of Alice, on the fake PDS.
 */
final class FakeSkyreader
{
    /**
     * @param array<string, ?string> $feeds the source type of each followed feed, by address: null for RSS
     */
    public static function follow(array $feeds): void
    {
        foreach ($feeds as $address => $sourceType) {
            $key = \sprintf(
                '3m6tid%07d',
                \count(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, SkyreaderSelection::COLLECTION)) + 1,
            );
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, SkyreaderSelection::COLLECTION, $key, [
                '$type' => SkyreaderSelection::COLLECTION,
                'feedUrl' => $address,
                'title' => "Feed {$key}",
                'createdAt' => '2026-11-20T10:00:00.000Z',
                ...(null === $sourceType ? [] : ['sourceType' => $sourceType]),
            ]);
        }
    }

    public static function followMany(int $count): void
    {
        self::follow(array_fill_keys(
            array_map(
                static fn(int $number): string => "https://feeds.example/{$number}.xml",
                range(start: 1, end: $count),
            ),
            value: null,
        ));
    }
}
