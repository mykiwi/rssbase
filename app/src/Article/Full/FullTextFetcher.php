<?php

declare(strict_types=1);

namespace App\Article\Full;

use App\Article\ArticleBodies;
use App\Article\ArticleText;
use App\AtProto\Deadline;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\FeedAddress;
use App\Feed\FeedFetcher;
use App\Repository\ArticleRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Fetches the page of an article as an anonymous visitor would, and keeps the text that it holds, for every reader of
 * the feed: when a reader asks for it (FetchFullArticleHandler), and when the feed gives a short excerpt of an article
 * to analyze (App\Article\Analysis\AnalyzeArticleHandler).
 */
final readonly class FullTextFetcher
{
    private const float MAX_DURATION = 15.0;

    public function __construct(
        private ArticleRepository $articles,
        private ArticleBodies $bodies,
        private FeedFetcher $fetcher,
        private ClockInterface $clock,
    ) {}

    /**
     * @return ?string null when the page does not answer, or holds no text
     */
    public function fetch(?string $url): ?string
    {
        $address = null === $url ? null : FeedAddress::tryFrom($url);
        if (null === $address) {
            return null;
        }

        try {
            $page = $this->fetcher->fetch($address, Deadline::in(self::MAX_DURATION, $this->clock));
        } catch (FeedNotFound|FeedTooLarge|FeedUnreachable) {
            return null;
        }

        return ArticleExtractor::extract($page->content, $page->location->value);
    }

    /**
     * The text first, then the state: a worker stopped in between leaves the request, which times out.
     */
    public function keep(Uuid $id, string $feedKey, string $text): void
    {
        $this->bodies->writeFullContent($feedKey, $id, $text);
        $this->articles->recordFullText($id, FullState::Fetched, ArticleText::readingMinutes($text));
    }
}
