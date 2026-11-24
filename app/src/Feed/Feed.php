<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed that was read: its address after the redirections, and what it announces of itself.
 */
final readonly class Feed
{
    public function __construct(
        public FeedAddress $address,
        public ?string $title,
        public ?string $siteUrl,
    ) {}
}
