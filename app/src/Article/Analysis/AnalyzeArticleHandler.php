<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Repository\ArticleAnalysisRepository;
use Psr\Clock\ClockInterface;
use Sentry\Unit;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Asks a language model what an article is (its text: TextToAnalyze), and keeps its answer for every reader of the
 * feed.
 *
 * When no model answers, the handler queues the article again, later, rather than failing the message: a refusal of a
 * free offer is expected, and would otherwise send an event to Sentry. After the last attempt, the hourly catch-up
 * (QueueMissingAnalysesHandler) tries again for 48 hours. The metric "article.analysis" of Sentry counts each
 * result: "analyzed", "retried" or "failed", by origin, and "article.analysis.delay" measures the delay from the arrival
 * of an article to its analysis, by origin too.
 */
#[AsMessageHandler]
final readonly class AnalyzeArticleHandler
{
    /**
     * The first attempt and its retries, 1, 4 and 16 minutes apart.
     */
    public const int ATTEMPTS = 4;

    private const int FIRST_RETRY_DELAY = 60_000;

    public function __construct(
        private ArticleAnalysisRepository $analyses,
        private TextToAnalyze $texts,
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

        $text = $this->texts->of($id, $article);
        if (null === $text) {
            return;
        }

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
            'origin' => $message->origin->value,
        ]);
        $metrics->distribution(
            'article.analysis.delay',
            value: $now->getTimestamp() - $article->firstSeenAt->getTimestamp(),
            attributes: ['origin' => $message->origin->value],
            unit: Unit::second(),
        );
        if (null !== $answered->tokens) {
            $metrics->count('article.analysis.tokens', value: $answered->tokens, attributes: [
                'platform' => $answered->platform,
            ]);
        }
    }

    private function retry(AnalyzeArticle $message): void
    {
        $attempt = $message->attempt + 1;
        $origin = $message->origin->value;
        if ($attempt >= self::ATTEMPTS) {
            \Sentry\traceMetrics()->count('article.analysis', value: 1, attributes: [
                'result' => 'failed',
                'origin' => $origin,
            ]);

            return;
        }

        \Sentry\traceMetrics()->count('article.analysis', value: 1, attributes: [
            'result' => 'retried',
            'origin' => $origin,
        ]);
        $this->bus->dispatch(new AnalyzeArticle($message->article, $message->origin, $attempt), [
            new DelayStamp(self::FIRST_RETRY_DELAY * (int) 4 ** $message->attempt),
        ]);
    }
}
