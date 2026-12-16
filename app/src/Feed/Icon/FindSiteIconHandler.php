<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\Feed\FeedAddress;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the home page of a site that articles link to for its icon and the feeds that it announces.
 */
#[AsMessageHandler]
final readonly class FindSiteIconHandler
{
    public function __construct(
        private SiteIcon $icon,
        private SiteIcons $icons,
    ) {}

    public function __invoke(FindSiteIcon $find): void
    {
        $site = FeedAddress::tryFrom($find->origin);
        $this->icons->found($find->origin, null === $site ? new SiteHome(null, []) : $this->icon->home($site));
    }
}
