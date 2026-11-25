<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * A feed that an account follows, as the page of the feed shows it.
 */
final readonly class FollowedFeed
{
    /**
     * @param string $title the title of the subscription, else the one the feed announces, else its address
     */
    public function __construct(
        public string $key,
        public string $title,
        public ?string $siteUrl,
    ) {}
}
