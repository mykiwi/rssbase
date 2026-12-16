<?php

declare(strict_types=1);

namespace App\Feed\Announced;

use App\Article\ArticleTarget;
use App\Entity\Feed;
use App\Repository\AccountFeedCategoryRepository;
use App\Repository\AnnouncedFeedRows;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Asks, after a reading, for the search of the feeds that the pages of the recent articles of the feed announce, when
 * an account puts the feed in the category "aggregator" and an article waits for it: its new articles, the ones received
 * before the feed entered the category, and the ones received before the search existed.
 */
final readonly class AnnouncedFeedsSearches
{
    public function __construct(
        private AccountFeedCategoryRepository $categories,
        private AnnouncedFeedRows $rows,
        private ClockInterface $clock,
        private MessageBusInterface $bus,
    ) {}

    public function ask(Feed $feed): void
    {
        $feedId = $feed->getId();
        if (
            null === $feedId
            || !$this->categories->hasFeedIn($feedId, ArticleTarget::CATEGORY)
            || !$this->rows->hasPending($feedId, $this->clock->now()->modify(SearchAnnouncedFeedsHandler::PERIOD))
        ) {
            return;
        }

        $this->bus->dispatch(new SearchAnnouncedFeeds($feedId));
    }
}
