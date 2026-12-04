<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed that an address answered, and the document it came in: a first reading applies it without asking the site
 * again.
 */
final readonly class OpenedFeed
{
    public function __construct(
        public Feed $feed,
        public FetchedDocument $document,
    ) {}
}
