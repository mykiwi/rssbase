<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\Feed\FeedAddress;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the page of the site of a feed for its icon.
 */
#[AsMessageHandler]
final readonly class FindFeedIconHandler
{
    public function __construct(
        private FeedRepository $feeds,
        private SiteIcon $icons,
        private ClockInterface $clock,
    ) {}

    public function __invoke(FindFeedIcon $find): void
    {
        $feed = $this->feeds->findOneByKey($find->feedKey);
        $site = FeedAddress::tryFrom($feed?->getSiteUrl() ?? $feed?->getUrl() ?? '');
        if (null === $feed || null === $site) {
            return;
        }

        $feed->iconFound($this->icons->find($site), $this->clock->now());
        $this->feeds->save($feed);
    }
}
