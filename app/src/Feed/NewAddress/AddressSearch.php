<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

use App\AtProto\Deadline;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedAddress;
use App\Feed\FeedDocument;
use App\Feed\FeedFetcher;
use App\Feed\FeedPage;
use App\Feed\FetchedDocument;
use App\Feed\Validators;
use Psr\Clock\ClockInterface;

/**
 * Searches the site of a failing feed for the feed that replaces it. A first wave reads the pages of the site and the
 * usual addresses of a feed (SiteAddresses). A second wave reads the feeds that those pages announce. Every address
 * comes from the site or from its pages, after the redirections that the site gives.
 * Among the feeds found, Kinship chooses the one to propose. A feed that never answered has no title, no article and
 * no site: the search proposes the feed that the home page of its host announces, when the page announces only one.
 */
final readonly class AddressSearch
{
    /**
     * Seconds for each document, its redirections included. All the documents of a wave start at once (CONCURRENCY), so
     * that the two waves end in 30 seconds at most.
     */
    private const float DOCUMENT_DURATION = 15.0;

    private const int MAX_DOCUMENTS = 12;

    private const int MAX_ANNOUNCED = 8;

    /**
     * At least the documents of a wave: 7 in the first (3 pages and 4 usual addresses), MAX_ANNOUNCED in the second.
     */
    private const int CONCURRENCY = 8;

    public function __construct(
        private FeedFetcher $fetcher,
        private Kinship $kinship,
        private ClockInterface $clock,
    ) {}

    /**
     * @return ?FeedAddress the address of the feed found, at the end of its permanent redirections
     */
    public function search(Feed $feed): ?FeedAddress
    {
        $old = $feed->address();
        $feedId = $feed->getId();
        if (null === $old || null === $feedId) {
            return null;
        }

        $neverRead = null === $feed->getLastSucceededAt();
        $first = $neverRead
            ? SiteAddresses::ofHost($old)
            : SiteAddresses::ofSite($old, FeedAddress::tryFrom($feed->getSiteUrl() ?? ''));
        $documents = $this->read($first->all());
        $feeds = self::feedsOf($documents);
        $announced = self::announcedBy(array_diff_key(array_intersect_key($documents, $first->pages), $feeds));
        unset($announced[$old->recordKey()]);
        $next = \array_slice(
            array_diff_key($announced, $first->all()),
            offset: 0,
            length: min(self::MAX_ANNOUNCED, self::MAX_DOCUMENTS - \count($first->all())),
            preserve_keys: true,
        );
        $feeds += self::feedsOf($this->read($next));

        if ($neverRead) {
            return 1 === \count($announced) ? $feeds[array_key_first($announced)]->address ?? null : null;
        }

        return $this->kinship->closest($feed, $feedId, $old, $feeds, array_keys($announced));
    }

    /**
     * Reads the documents at once, each in its own time.
     *
     * @param array<string, FeedAddress> $addresses by the key of the address
     *
     * @return array<string, FetchedDocument> the documents that answered, by the key of their address, in the order of
     *                                        the addresses
     */
    private function read(array $addresses): array
    {
        $fetched = iterator_to_array($this->fetcher->fetchEach(
            array_map(static fn(FeedAddress $address): array => [$address, new Validators()], $addresses),
            fn(): Deadline => Deadline::in(self::DOCUMENT_DURATION, $this->clock),
            self::CONCURRENCY,
        ));

        $documents = [];
        foreach (array_keys($addresses) as $key) {
            $outcome = $fetched[$key] ?? null;
            if ($outcome instanceof FetchedDocument) {
                $documents[$key] = $outcome;
            }
        }

        return $documents;
    }

    /**
     * @param array<string, FetchedDocument> $documents
     *
     * @return array<string, ReadFeed> the documents that are feeds
     */
    private static function feedsOf(array $documents): array
    {
        $feeds = [];
        foreach ($documents as $key => $document) {
            $feed = FeedDocument::read($document->content, $document->kept, $document->location);
            if (null !== $feed) {
                $feeds[$key] = $feed;
            }
        }

        return $feeds;
    }

    /**
     * @param array<string, FetchedDocument> $pages in order
     *
     * @return array<string, FeedAddress> the feeds that the pages announce, each once, in the order of the pages, by key
     */
    private static function announcedBy(array $pages): array
    {
        $announced = [];
        foreach ($pages as $page) {
            foreach (FeedPage::candidates($page->content, $page->location) as $candidate) {
                $announced[$candidate->address->recordKey()] ??= $candidate->address;
            }
        }

        return $announced;
    }
}
