<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleBodies;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedEntry;
use App\Feed\Icon\FindFeedIcon;
use App\Repository\ArticleRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Messenger\Monitor\Stamp\DisableMonitoringStamp;

/**
 * Keeps the articles that a reading finds: their contents first, in the file of the feed, then their rows. A worker
 * stopped in between leaves at worst a content without a row, which the next reading writes again. A content is
 * written again only when it changed. Once a week, the reading asks for the icon of the site. The new articles count in
 * the metric "article.arrival" of Sentry.
 */
final readonly class ArticleRecorder
{
    public function __construct(
        private ArticleRepository $articles,
        private ArticleBodies $bodies,
        private MessageBusInterface $bus,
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

        $rows = [];
        $arrivals = [];
        $contents = [];
        foreach ($entries as $entry) {
            $found = $known[$entry->identity] ?? null;
            $row = new EntryRow($found['id'] ?? Uuid::v7(), $entry, $now);
            if (null === $found) {
                $arrivals[] = $row->id;
            }

            if (($found['bodyHash'] ?? null) !== $row->bodyHash) {
                $contents[] = [$row->id, $entry->content];
            }

            $rows[] = $row;
        }

        $this->bodies->writeContents($feed->getRecordKey(), $contents);
        $this->articles->record($feedId, $rows, $arrivals);
        if ([] !== $arrivals) {
            \Sentry\traceMetrics()->count('article.arrival', value: \count($arrivals));
        }

        if ($feed->needsIcon($now)) {
            $this->bus->dispatch(new FindFeedIcon($feed->getRecordKey()), [new DisableMonitoringStamp()]);
        }
    }
}
