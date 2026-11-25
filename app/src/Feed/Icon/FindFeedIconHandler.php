<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Reads the page of the site of a feed for its icon. A site that does not answer leaves the icon of the root of the
 * site: the relay shows the neutral icon when that one does not answer either.
 */
#[AsMessageHandler]
final readonly class FindFeedIconHandler
{
    private const float MAX_DURATION = 10.0;

    public function __construct(
        private FeedRepository $feeds,
        private FeedFetcher $fetcher,
        private ClockInterface $clock,
    ) {}

    public function __invoke(FindFeedIcon $find): void
    {
        $feed = $this->feeds->findOneByKey($find->feedKey);
        $site = FeedAddress::tryFrom($feed?->getSiteUrl() ?? $feed?->getUrl() ?? '');
        if (null === $feed || null === $site) {
            return;
        }

        try {
            $page = $this->fetcher->fetch($site, Deadline::in(self::MAX_DURATION, $this->clock));
            $icon = SiteIcon::of($page->content, $page->location);
        } catch (FeedNotFound|FeedTooLarge|FeedUnreachable) {
            $icon = SiteIcon::of('', $site);
        }

        $feed->iconFound($icon, $this->clock->now());
        $this->feeds->save($feed);
    }
}
