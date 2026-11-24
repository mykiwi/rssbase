<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed that was read: its address after the redirections, what it announces of itself, and its entries.
 */
final readonly class Feed
{
    /**
     * @param list<FeedEntry> $entries in the order of the document, each identity once
     */
    public function __construct(
        public FeedAddress $address,
        public ?string $title,
        public ?string $siteUrl,
        public array $entries = [],
    ) {}
}
