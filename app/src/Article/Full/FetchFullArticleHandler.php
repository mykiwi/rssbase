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
use App\Mercure\AccountHub;
use App\Repository\ArticleRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Fetches the page of an article as an anonymous visitor would, and keeps the text that it holds, for every reader
 * of the feed. A page that does not answer, or that holds no text, leaves the content of the feed, and the button
 * comes back.
 */
#[AsMessageHandler]
final readonly class FetchFullArticleHandler
{
    private const float MAX_DURATION = 15.0;

    public function __construct(
        private ArticleRepository $articles,
        private ArticleBodies $bodies,
        private FeedFetcher $fetcher,
        private AccountHub $accounts,
        private ClockInterface $clock,
    ) {}

    public function __invoke(FetchFullArticle $fetch): void
    {
        $id = Uuid::isValid($fetch->article) ? Uuid::fromString($fetch->article) : null;
        $article = null === $id ? null : $this->articles->findForFullText($id);

        if (null !== $id && null !== $article) {
            $text = $this->fullText($article['url']);
            null === $text
                ? $this->articles->recordFullText($id, FullState::Failed, readingMinutes: null)
                : $this->keep($id, $article['feedKey'], $text);
        }

        $this->accounts->announce($fetch->announceTo);
    }

    private function fullText(?string $url): ?string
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
    private function keep(Uuid $id, string $feedKey, string $text): void
    {
        $this->bodies->writeFullContent($feedKey, $id, $text);
        $this->articles->recordFullText($id, FullState::Fetched, ArticleText::readingMinutes($text));
    }
}
