<?php

declare(strict_types=1);

namespace App\Article\Full;

use App\Mercure\AccountHub;
use App\Repository\ArticleRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Fetches the page of an article that a reader asks for. A page that does not answer, or that holds no text, leaves
 * the content of the feed, and the button comes back.
 */
#[AsMessageHandler]
final readonly class FetchFullArticleHandler
{
    public function __construct(
        private ArticleRepository $articles,
        private FullTextFetcher $fullText,
        private AccountHub $accounts,
    ) {}

    public function __invoke(FetchFullArticle $fetch): void
    {
        $id = Uuid::isValid($fetch->article) ? Uuid::fromString($fetch->article) : null;
        $article = null === $id ? null : $this->articles->findForFullText($id);

        if (null !== $id && null !== $article) {
            $text = $this->fullText->fetch($article['url']);
            null === $text
                ? $this->articles->recordFullText($id, FullState::Failed, readingMinutes: null)
                : $this->fullText->keep($id, $article['feedKey'], $text);
        }

        $this->accounts->announce($fetch->announceTo);
    }
}
