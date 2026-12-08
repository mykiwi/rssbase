<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Article\ArticleBodies;
use App\Article\ArticleText;
use App\Article\Full\FullState;
use App\Article\Full\FullTextFetcher;
use App\Repository\ArticleAnalysisRepository;
use Psr\Clock\ClockInterface;
use Sentry\Unit;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Asks a language model what an article is, and keeps its answer for every reader of the feed. When the feed gives a
 * short excerpt, the page of the article is fetched first, and kept as its full text, as a reader who asks for it would.
 *
 * When no model answers, the handler queues the article again, later, rather than failing the message: a refusal of a
 * free offer is expected, and would otherwise send an event to Sentry. After the last attempt, the hourly catch-up
 * (QueueMissingAnalysesHandler) tries again for 48 hours. The metric "article.analysis" of Sentry counts each
 * result: "analyzed", "retried" or "failed".
 */
#[AsMessageHandler]
final readonly class AnalyzeArticleHandler
{
    /**
     * Below this many words, the text of the feed is an excerpt.
     */
    public const int EXCERPT_WORDS = 150;

    /**
     * The first attempt and its retries, 1, 4 and 16 minutes apart.
     */
    public const int ATTEMPTS = 4;

    private const int FIRST_RETRY_DELAY = 60_000;

    // The services of an analysis, from its article to its answer.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private ArticleAnalysisRepository $analyses,
        private ArticleBodies $bodies,
        private FullTextFetcher $fullText,
        private LanguageModels $models,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {}

    public function __invoke(AnalyzeArticle $message): void
    {
        $id = Uuid::isValid($message->article) ? Uuid::fromString($message->article) : null;
        $article = null === $id ? null : $this->analyses->findToAnalyze($id);
        if (null === $id || null === $article || !$article->needsAnalysis() || !$this->models->isConfigured()) {
            return;
        }

        $text = $this->text($id, $article);
        $answered = $this->models->analyze(AnalysisPrompt::messages($article->title, $article->url, $text));
        if (null === $answered) {
            $this->retry($message);

            return;
        }

        $now = $this->clock->now();
        $this->analyses->save($id, $article->feedId, $answered, AnalysisPrompt::VERSION, $now);

        $metrics = \Sentry\traceMetrics();
        $metrics->count('article.analysis', value: 1, attributes: [
            'result' => 'analyzed',
            'platform' => $answered->platform,
        ]);
        $metrics->distribution(
            'article.analysis.delay',
            value: $now->getTimestamp() - $article->firstSeenAt->getTimestamp(),
            unit: Unit::second(),
        );
        if (null !== $answered->tokens) {
            $metrics->count('article.analysis.tokens', value: $answered->tokens, attributes: [
                'platform' => $answered->platform,
            ]);
        }
    }

    private function text(Uuid $id, ArticleToAnalyze $article): string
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
        // The worker of the feeds erases a forgotten feed with its file, and the write above may have created the file
        // again.
        if (!$this->analyses->exists($id)) {
            $this->bodies->forget($article->feedKey);
        }

        return ArticleText::text($fullText);
    }

    private function retry(AnalyzeArticle $message): void
    {
        $attempt = $message->attempt + 1;
        if ($attempt >= self::ATTEMPTS) {
            \Sentry\traceMetrics()->count('article.analysis', value: 1, attributes: ['result' => 'failed']);

            return;
        }

        \Sentry\traceMetrics()->count('article.analysis', value: 1, attributes: ['result' => 'retried']);
        $this->bus->dispatch(new AnalyzeArticle($message->article, $attempt), [
            new DelayStamp(self::FIRST_RETRY_DELAY * (int) 4 ** $message->attempt),
        ]);
    }
}
