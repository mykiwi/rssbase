<?php

declare(strict_types=1);

namespace App\Feed\Icon;

/**
 * Find the icon of a site that articles link to (SiteIcons).
 */
final readonly class FindSiteIcon
{
    /**
     * @param string $origin "https://www.blog.test"
     */
    public function __construct(
        public string $origin,
    ) {}
}
