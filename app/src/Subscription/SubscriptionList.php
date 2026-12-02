<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Repo\Record;

/**
 * The subscriptions as "Subscriptions" shows them: one line per feed, the most recent subscription first. A record that
 * the lexicon does not allow is left out.
 */
final class SubscriptionList
{
    /**
     * @param list<Record> $records
     *
     * @return list<Subscription>
     */
    public static function of(array $records, Place $place = Place::Repository): array
    {
        return self::combined(array_values(array_filter(array_map(
            static fn(Record $record): ?Subscription => Subscription::fromRecord($record, $place),
            $records,
        ))));
    }

    /**
     * @param list<Subscription> $subscriptions from one place or several
     *
     * @return list<Subscription>
     */
    public static function combined(array $subscriptions): array
    {
        $byFeed = [];
        foreach ($subscriptions as $subscription) {
            $known = $byFeed[$subscription->key()] ?? null;
            $byFeed[$subscription->key()] = null === $known ? $subscription : $known->merged($subscription);
        }

        $combined = array_values($byFeed);
        usort(
            $combined,
            static fn(Subscription $a, Subscription $b): int => (
                [$b->createdAt, $a->key()] <=> [
                    $a->createdAt,
                    $b->key(),
                ]
            ),
        );

        return $combined;
    }
}
