<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Identity\Did;

/**
 * Read a feed again. A reader who waits for it is told on the topic of its account once the reading ends.
 */
final readonly class RefreshFeed
{
    public function __construct(
        public string $feedKey,
        public ?Did $announceTo = null,
    ) {}
}
