<?php

declare(strict_types=1);

namespace App\Feed\Announced;

use App\Article\ArticleTarget;
use App\Article\LinkedSite;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedCategoryRepository;
use App\Repository\AnnouncedFeedRows;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Looks for the feeds that the pages of the recent articles of a feed announce, for the button "Subscribe" of their
 * lines, while an account puts the feed in the category "aggregator". An article takes the result of another copy of
 * its page, else the feeds of its page, else those of the home page of its site (PageFeeds). A batch at a time, on the
 * transport that the worker takes last: the message comes again while articles wait.
 */
#[AsMessageHandler]
final readonly class SearchAnnouncedFeedsHandler
{
    /**
     * The articles of a message: 2 waves of pages, and 2 of home pages at most, 60 seconds when every site takes its
     * 15 seconds. A message holds the single worker, so a reading that a reader waits for waits behind it.
     */
    public const int BATCH = 12;

    /**
     * The articles older than this are not looked at, the ones received before a feed enters the category included.
     */
    public const string PERIOD = '-30 days';

    public function __construct(
        private AnnouncedFeedRows $rows,
        private AccountFeedCategoryRepository $categories,
        private PageFeeds $pages,
        private ClockInterface $clock,
        private MessageBusInterface $bus,
    ) {}

    public function __invoke(SearchAnnouncedFeeds $search): void
    {
        if (!$this->categories->hasFeedIn($search->feedId, ArticleTarget::CATEGORY)) {
            return;
        }

        $pending = $this->rows->pending($search->feedId, $this->clock->now()->modify(self::PERIOD), self::BATCH);
        $searched = $this->rows->searched(array_values(array_filter(array_column($pending, 'pageKey'))));

        $found = [];
        $pages = [];
        foreach ($pending as $article) {
            $id = bin2hex($article['id']);
            $kept = null === $article['pageKey'] ? null : $searched[bin2hex($article['pageKey'])] ?? null;
            $origin = LinkedSite::of($article['page'], $article['feedSite'])?->origin;
            if (null !== $kept || null === $origin) {
                $found[$id] = $kept ?? [];
                continue;
            }

            $pages[$id] = ['page' => FeedAddress::tryFrom($article['page']), 'origin' => $origin];
        }

        $this->rows->write([...$found, ...$this->pages->of($pages)]);

        if (self::BATCH === \count($pending)) {
            $this->bus->dispatch($search);
        }
    }
}
