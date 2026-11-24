<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleBodies;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedEntry;
use App\Repository\ArticleRepository;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps the articles that a reading finds: their contents first, in the file of the feed, then their rows. A worker
 * stopped in between leaves at worst a content without a row, which the next reading writes again. A content is
 * written again only when it changed.
 */
final readonly class ArticleRecorder
{
    public function __construct(
        private ArticleRepository $articles,
        private ArticleBodies $bodies,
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
        $contents = [];
        foreach ($entries as $entry) {
            $found = $known[$entry->identity] ?? null;
            $row = new EntryRow($found['id'] ?? Uuid::v7(), $entry, $now);
            if (($found['bodyHash'] ?? null) !== $row->bodyHash) {
                $contents[] = [$row->id, $entry->content];
            }

            $rows[] = $row;
        }

        $this->bodies->writeContents($feed->getRecordKey(), $contents);
        $this->articles->record($feedId, $rows);
    }
}
