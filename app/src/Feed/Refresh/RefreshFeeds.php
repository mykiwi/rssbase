<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\AtProto\Identity\Did;

/**
 * Read feeds again, together. A reader who waits for them is told on the topic of its account as each reading ends.
 */
final readonly class RefreshFeeds
{
    /**
     * @param list<string> $feedKeys
     */
    public function __construct(
        public array $feedKeys,
        public ?Did $announceTo = null,
    ) {}
}
