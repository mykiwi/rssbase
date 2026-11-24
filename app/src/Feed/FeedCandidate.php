<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed that a page announces, which has not been read: the user chooses it by its title.
 */
final readonly class FeedCandidate
{
    public function __construct(
        public FeedAddress $address,
        public string $title,
    ) {}
}
