<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

use App\Article\LinkedSite;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;

/**
 * The feeds found that may replace a failing one: those that a page of the site announces, in their order, then those
 * that live on the site, in the order of the reading. The failing feed itself is never one, under any of its
 * addresses.
 */
final class Candidates
{
    /**
     * @param array<string, ReadFeed> $feeds     by the key of the address that was read, in the order of the reading
     * @param list<string>            $announced the keys of the feeds that the pages announce, in their order
     * @param list<string>            $sites     the sites where a feed that no page announces may live
     *
     * @return list<ReadFeed>
     */
    public static function of(Feed $feed, array $feeds, array $announced, array $sites): array
    {
        $ordered = [
            ...array_map(static fn(string $key): ?ReadFeed => $feeds[$key] ?? null, $announced),
            ...array_values(array_filter(
                array_diff_key($feeds, array_flip($announced)),
                static fn(ReadFeed $found): bool => \in_array(
                    LinkedSite::nameOf($found->address->value),
                    $sites,
                    strict: true,
                ),
            )),
        ];

        $candidates = [];
        foreach ($ordered as $found) {
            if (null === $found || $feed->isAt($found->address)) {
                continue;
            }

            $candidates[] = $found;
        }

        return $candidates;
    }
}
