<?php

declare(strict_types=1);

namespace App\Feed\Icon;

/**
 * What the home page of a site gives, read once for both: its icon, and the feeds that it announces, which the button
 * "Subscribe" of a line proposes when the page of the article announces none (App\Feed\Announced\).
 */
final readonly class SiteHome
{
    /**
     * @param list<array{url: string, title: string}> $feeds App\Feed\Announced\AnnouncedFeeds
     */
    public function __construct(
        public ?string $icon,
        public array $feeds,
    ) {}
}
