<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\Analysis\ArticleAnalyses;
use App\Article\ArticleBodies;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedEntry;
use App\Feed\Icon\FindFeedIcon;
use App\Feed\Icon\LinkedSiteIcons;
use App\Repository\ArticleRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * Keeps the articles that a reading finds: their contents first, in the file of the feed, then their rows. A worker
 * stopped in between leaves at worst a content without a row, which the next reading writes again. A content is
 * written again only when it changed. Once a week, the reading asks for the icon of the site, and each time for the
 * icons of the other sites that its entries link to (LinkedSiteIcons). The new articles count in the metric
 * "article.arrival" of Sentry, and go to a language model when the analysis of their feed is on.
 */
final readonly class ArticleRecorder
{
    public function __construct(
        private ArticleRepository $articles,
        private ArticleBodies $bodies,
        private MessageBusInterface $bus,
        private ArticleAnalyses $analyses,
        private LinkedSiteIcons $linkedSiteIcons,
    ) {}

    /**
     * The entries go in the reverse order of the document: their ids grow, and an article that has the date of
     * another stays after it in the lists, as in its feed.
     */
    public function record(Feed $feed, ReadFeed $read, \DateTimeImmutable $now): void
    {
        $feedId = $feed->getId() ?? throw new \LogicException('The feed is not stored.');
        $entries = array_reverse($read->entries);
        $known = $this->articles->findKnown($feedId, array_map(
            static fn(FeedEntry $entry): string => $entry->identity,
            $entries,
        ));

        $site = $feed->getSiteUrl() ?? $feed->getUrl();
        $rows = [];
        $arrivals = [];
        $contents = [];
        foreach ($entries as $entry) {
            $found = $known[$entry->identity] ?? null;
            $row = new EntryRow($found['id'] ?? Uuid::v7(), $entry, $now, $site, $found);
            if (null === $found) {
                $arrivals[] = $row->id;
            }

            if (($found['bodyHash'] ?? null) !== $row->bodyHash) {
                $contents[] = [$row->id, $entry->content];
            }

            $rows[] = $row;
        }

        $this->bodies->writeContents($feed->getRecordKey(), $contents);
        $this->articles->record($feedId, $rows, $arrivals, $known);
        if ([] !== $arrivals) {
            \Sentry\traceMetrics()->count('article.arrival', value: \count($arrivals));
        }

        $this->analyses->queueArrivals($feed, $arrivals);

        if ($feed->needsIcon($now)) {
            $this->bus->dispatch(new FindFeedIcon($feed->getRecordKey()), [new DisableMonitoringStamp()]);
        }

        $this->linkedSiteIcons->find($feedId, $site, $rows);
    }
}
