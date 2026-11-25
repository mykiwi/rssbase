<?php

declare(strict_types=1);

namespace App\Feed\Icon;

/**
 * Find the icon of the site of a feed.
 */
final readonly class FindFeedIcon
{
    public function __construct(
        public string $feedKey,
    ) {}
}
