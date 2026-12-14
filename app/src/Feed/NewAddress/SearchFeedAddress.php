<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

/**
 * Search the site of a failing feed for its new address.
 */
final readonly class SearchFeedAddress
{
    public function __construct(
        public string $feedKey,
    ) {}
}
