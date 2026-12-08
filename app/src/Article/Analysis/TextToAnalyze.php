<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Article\ArticleBodies;
use App\Article\ArticleText;
use App\Article\Full\FullState;
use App\Article\Full\FullTextFetcher;
use App\Repository\ArticleAnalysisRepository;
use App\Repository\FeedRepository;
use Symfony\Component\Uid\Uuid;

/**
 * The text of an article that a language model reads: the content that its feed gives, or, when the feed gives a short
 * excerpt, the page of the article, fetched first and kept as its full text, as a reader who asks for it would.
 */
final readonly class TextToAnalyze
{
    /**
     * Below this many words, the text of the feed is an excerpt.
     */
    public const int EXCERPT_WORDS = 150;

    public function __construct(
        private ArticleBodies $bodies,
        private FullTextFetcher $fullText,
        private ArticleAnalysisRepository $analyses,
        private FeedRepository $feeds,
    ) {}

    /**
     * @return ?string null when the article left RssBase meanwhile
     */
    public function of(Uuid $id, ArticleToAnalyze $article): ?string
    {
        $body = $this->bodies->read($article->feedKey, $id);
        $text = ArticleText::text($body->fullContent ?? $body->content);
        if (
            ArticleText::words($text) >= self::EXCERPT_WORDS
            || null !== $body->fullContent
            || FullState::Failed === $article->fullState
        ) {
            return $text;
        }

        // A page that does not answer leaves the excerpt, and the state of the article as it was: the button of the
        // full article stays for its readers.
        $fullText = $this->fullText->fetch($article->url);
        if (null === $fullText) {
            return $text;
        }

        $this->fullText->keep($id, $article->feedKey, $fullText);
        if (!$this->analyses->articleExists($id)) {
            // The feed was erased during the fetch, and the write above created its file again.
            if (null === $this->feeds->findOneByKey($article->feedKey)) {
                $this->bodies->forget($article->feedKey);
            }

            return null;
        }

        return ArticleText::text($fullText);
    }
}
