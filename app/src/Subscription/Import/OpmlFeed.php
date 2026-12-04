<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\FeedAddress;

/**
 * A feed that an OPML file lists, with the title and the folder that the other reader gave it.
 */
final readonly class OpmlFeed
{
    public function __construct(
        public FeedAddress $address,
        public ?string $title,
        public ?string $folder,
    ) {}
}
