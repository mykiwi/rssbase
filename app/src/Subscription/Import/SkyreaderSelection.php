<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\JsonObject;
use App\AtProto\Repo\Record;
use App\AtProto\Repo\RecordDatetime;
use App\Feed\FeedAddress;
use App\Feed\FeedTitle;
use App\Subscription\Subscription;

/**
 * The subscriptions that the records of Skyreader give: its RSS and Atom feeds, each once, with the title and the
 * date that Skyreader keeps. Skyreader also follows sources that are not feeds, which a "sourceType" names.
 *
 * @see forge/story/003-f-abonnement-flux/pitch.md, the annex: the schema of app.skyreader.feed.subscription
 */
final class SkyreaderSelection
{
    public const string COLLECTION = 'app.skyreader.feed.subscription';

    /**
     * @param list<Record> $records
     *
     * @return list<Subscription> by record key, so that two imports of one account write the same batches
     */
    public static function subscriptionsOf(array $records, \DateTimeImmutable $now): array
    {
        $byFeed = [];
        foreach ($records as $record) {
            $subscription = self::subscription($record->value, $now);
            if (null !== $subscription) {
                $known = $byFeed[$subscription->key()] ?? null;
                $byFeed[$subscription->key()] = null === $known ? $subscription : $known->merged($subscription);
            }
        }

        ksort($byFeed, \SORT_STRING);

        return array_values($byFeed);
    }

    /**
     * The title is the one the user chose in Skyreader, else the one of the feed. A record without a readable date
     * keeps its feed, at the date of the import.
     */
    private static function subscription(JsonObject $value, \DateTimeImmutable $now): ?Subscription
    {
        $feed = FeedAddress::tryFrom($value->string('feedUrl') ?? '');

        if (null === $feed || 'rss' !== ($value->string('sourceType') ?? 'rss')) {
            return null;
        }

        return new Subscription(
            $feed,
            FeedTitle::of($value->string('customTitle')) ?? FeedTitle::of($value->string('title')),
            FeedAddress::tryFrom($value->string('siteUrl') ?? '')?->value,
            RecordDatetime::read($value->string('createdAt')) ?? $now,
            [$feed->recordKey()],
        );
    }
}
