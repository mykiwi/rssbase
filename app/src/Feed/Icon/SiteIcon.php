<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\AtProto\Deadline;
use App\Feed\Announced\AnnouncedFeeds;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Feed\FeedPage;
use App\Feed\FetchedDocument;
use App\Feed\WebAddress;
use Psr\Clock\ClockInterface;

/**
 * The icon that the page of a site announces in its head, else the one that browsers ask for at the root of the
 * site. A site that does not answer leaves the icon of its root: the relay shows the neutral icon when that one does
 * not answer either. The same reading gives the feeds that the page announces.
 *
 * @see https://html.spec.whatwg.org/multipage/links.html#rel-icon
 */
final readonly class SiteIcon
{
    private const float MAX_DURATION = 10.0;

    public function __construct(
        private FeedFetcher $fetcher,
        private ClockInterface $clock,
    ) {}

    public function find(FeedAddress $site): ?string
    {
        return $this->home($site)->icon;
    }

    public function home(FeedAddress $site): SiteHome
    {
        try {
            return self::homeOf($this->fetcher->fetch($site, Deadline::in(self::MAX_DURATION, $this->clock)), $site);
        } catch (FeedNotFound|FeedTooLarge|FeedUnreachable $failure) {
            return self::homeOf($failure, $site);
        }
    }

    /**
     * The icon and the feeds of a home page that FeedFetcher read, or failed to read.
     */
    public static function homeOf(
        FetchedDocument|FeedNotFound|FeedTooLarge|FeedUnreachable $page,
        FeedAddress $site,
    ): SiteHome {
        return (
            $page instanceof FetchedDocument
                ? new SiteHome(
                    self::announced($page->content, $page->location),
                    AnnouncedFeeds::of(FeedPage::candidates($page->content, $page->location)),
                )
                : new SiteHome(self::announced('', $site), [])
        );
    }

    private static function announced(string $html, FeedAddress $page): ?string
    {
        $document = '' === $html ? null : \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR);

        foreach ($document?->querySelectorAll('link[rel][href]') ?? [] as $link) {
            $relations = $link instanceof \Dom\Element
                ? explode(' ', strtolower($link->getAttribute('rel') ?? ''))
                : [];
            if ($link instanceof \Dom\Element && \in_array('icon', $relations, strict: true)) {
                $icon = WebAddress::resolve($link->getAttribute('href') ?? '', $page);
                if (null !== $icon) {
                    return $icon;
                }
            }
        }

        return WebAddress::resolve('/favicon.ico', $page);
    }
}
