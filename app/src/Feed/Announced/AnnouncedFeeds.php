<?php

declare(strict_types=1);

namespace App\Feed\Announced;

use App\Feed\FeedAddress;
use App\Feed\FeedCandidate;

/**
 * The feeds that a page announces (App\Feed\FeedPage), as an article keeps those of its page and the cache of the sites
 * keeps those of a home page (App\Feed\Icon\SiteIcons): their addresses and their titles, in the order of the page.
 */
final class AnnouncedFeeds
{
    /**
     * A news site can announce a feed for each of its sections: "Choose a feed" lists the first ones.
     */
    public const int MAX = 20;

    /**
     * @param list<FeedCandidate> $candidates
     *
     * @return list<array{url: string, title: string}>
     */
    public static function of(array $candidates): array
    {
        return array_map(
            static fn(FeedCandidate $candidate): array => [
                'url' => $candidate->address->value,
                'title' => $candidate->title,
            ],
            \array_slice($candidates, offset: 0, length: self::MAX),
        );
    }

    /**
     * The feeds kept, as candidates again: an address that the rules of an address no longer accept is left out.
     *
     * @param list<array{url: string, title: string}> $feeds
     *
     * @return list<FeedCandidate>
     */
    public static function candidates(array $feeds): array
    {
        $candidates = [];
        foreach ($feeds as $feed) {
            $address = FeedAddress::tryFrom($feed['url']);
            if (null !== $address) {
                $candidates[] = new FeedCandidate($address, $feed['title']);
            }
        }

        return $candidates;
    }
}
