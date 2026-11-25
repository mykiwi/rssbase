<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Repo\Record;

/**
 * The records of the collection as "Subscriptions" shows them: one line per feed, the most recent subscription first.
 * A record that the lexicon does not allow is left out.
 */
final class SubscriptionList
{
    /**
     * @param list<Record> $records
     *
     * @return list<Subscription>
     */
    public static function of(array $records): array
    {
        $byFeed = [];
        foreach ($records as $record) {
            $subscription = Subscription::fromRecord($record);
            if (null !== $subscription) {
                $known = $byFeed[$subscription->key()] ?? null;
                $byFeed[$subscription->key()] = null === $known ? $subscription : $known->merged($subscription);
            }
        }

        $subscriptions = array_values($byFeed);
        usort(
            $subscriptions,
            static fn(Subscription $a, Subscription $b): int => (
                [$b->createdAt, $a->key()] <=> [
                    $a->createdAt,
                    $b->key(),
                ]
            ),
        );

        return $subscriptions;
    }
}
