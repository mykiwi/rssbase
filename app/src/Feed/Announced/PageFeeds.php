<?php

declare(strict_types=1);

namespace App\Feed\Announced;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Feed\FeedPage;
use App\Feed\FetchedDocument;
use App\Feed\Icon\SiteIcon;
use App\Feed\Icon\SiteIcons;
use App\Feed\Validators;
use Psr\Clock\ClockInterface;

/**
 * The feeds that the pages of articles announce, else the feeds that the home pages of their sites announce. The pages
 * are read at once, then the home pages that the cache of the sites does not hold, which keeps them with their icons
 * (SiteIcons).
 */
final readonly class PageFeeds
{
    private const int CONCURRENCY = 6;

    /**
     * Seconds for each page, its redirections included.
     */
    private const float PAGE_DURATION = 15.0;

    public function __construct(
        private FeedFetcher $fetcher,
        private SiteIcons $sites,
        private ClockInterface $clock,
    ) {}

    /**
     * @template K of array-key
     *
     * @param array<K, array{page: ?FeedAddress, origin: string}> $pages the page of each article, null when its
     *                                                                   address cannot be read, and the origin of its
     *                                                                   site (App\Article\LinkedSite)
     *
     * @return array<K, list<array{url: string, title: string}>>
     */
    public function of(array $pages): array
    {
        $feeds = [];
        $addresses = array_filter(array_map(static fn(array $page): ?FeedAddress => $page['page'], $pages));
        foreach ($this->read($addresses) as $key => $page) {
            $feeds[$key] = $page instanceof FetchedDocument
                ? AnnouncedFeeds::of(FeedPage::candidates($page->content, $page->location))
                : [];
        }

        $origins = [];
        foreach ($pages as $key => $page) {
            if ([] !== ($feeds[$key] ?? [])) {
                continue;
            }

            $origins[$key] = $page['origin'];
        }

        $homes = $this->homes(array_values(array_unique($origins)));
        foreach ($pages as $key => $_) {
            $feeds[$key] = [] === ($feeds[$key] ?? []) ? $homes[$origins[$key]] ?? [] : $feeds[$key];
        }

        return $feeds;
    }

    /**
     * @param list<string> $origins
     *
     * @return array<string, list<array{url: string, title: string}>> the feeds of each home page, by origin
     */
    private function homes(array $origins): array
    {
        $homes = [];
        $unknown = [];
        foreach ($origins as $origin) {
            $kept = $this->sites->feedsOf($origin);
            $site = FeedAddress::tryFrom($origin);
            if (null === $kept && null !== $site) {
                $unknown[$origin] = $site;
                continue;
            }

            $homes[$origin] = $kept ?? [];
        }

        foreach ($this->read($unknown) as $origin => $page) {
            $home = SiteIcon::homeOf($page, $unknown[$origin]);
            $this->sites->found($origin, $home);
            $homes[$origin] = $home->feeds;
        }

        return $homes;
    }

    /**
     * @template K of array-key
     *
     * @param array<K, FeedAddress> $addresses
     *
     * @return \Generator<K, FetchedDocument|FeedNotFound|FeedTooLarge|FeedUnreachable>
     */
    private function read(array $addresses): \Generator
    {
        return $this->fetcher->fetchEach(
            array_map(static fn(FeedAddress $address): array => [$address, new Validators()], $addresses),
            fn(): Deadline => Deadline::in(self::PAGE_DURATION, $this->clock),
            self::CONCURRENCY,
        );
    }
}
