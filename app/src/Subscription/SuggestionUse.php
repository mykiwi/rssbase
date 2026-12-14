<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Feed\FeedAddress;
use App\Repository\FeedReadingRepository;

/**
 * Counts in the metric "feed.address_suggestion.used" of Sentry the subscriptions that move to the new address that
 * the search of the site of their feed found (App\Feed\NewAddress\), without naming the feed or the account.
 */
final readonly class SuggestionUse
{
    public function __construct(
        private FeedReadingRepository $readings,
    ) {}

    public function count(Subscription $old, FeedAddress $new): void
    {
        $suggestion = $this->readings->findFailing($old->key())?->suggestion;
        if (null !== $suggestion && $suggestion->recordKey() === $new->recordKey()) {
            \Sentry\traceMetrics()->count('feed.address_suggestion.used', value: 1);
        }
    }
}
