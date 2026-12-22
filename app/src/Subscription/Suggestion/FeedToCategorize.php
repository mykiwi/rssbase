<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

/**
 * What a search of categories sends to the language model about a feed and the account that follows it.
 */
final readonly class FeedToCategorize
{
    /**
     * @param ?string      $title      the title that the feed announces, never the one that the reader chose
     * @param list<string> $articles   the titles of its last articles, the most recent first
     * @param list<string> $categories the categories that the model may know: those of the public subscriptions of the
     *                                 account and those of this subscription, the most used first
     * @param list<string> $set        the categories that this subscription has
     */
    public function __construct(
        public ?string $title,
        public ?string $siteUrl,
        public array $articles,
        public array $categories,
        public array $set,
    ) {}
}
