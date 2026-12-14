<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Searches the site of a feed for its new address, when the feed still needs it: two readings that fail close together
 * send two messages, and the second one finds the search done. Each search counts in the metric "feed.address_search"
 * of Sentry, by its result ("found" or "none").
 */
#[AsMessageHandler]
final readonly class SearchFeedAddressHandler
{
    public function __construct(
        private FeedRepository $feeds,
        private AddressSearch $search,
        private ClockInterface $clock,
    ) {}

    public function __invoke(SearchFeedAddress $message): void
    {
        $feed = $this->feeds->findOneByKey($message->feedKey);
        if (null === $feed || !$feed->needsAddressSearch($this->clock->now())) {
            return;
        }

        $found = $this->search->search($feed);
        $feed->addressSearched($found, $this->clock->now());
        $this->feeds->save($feed);
        \Sentry\traceMetrics()->count('feed.address_search', value: 1, attributes: [
            'result' => null === $found ? 'none' : 'found',
        ]);
    }
}
