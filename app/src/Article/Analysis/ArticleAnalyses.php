<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Entity\Feed;
use App\LanguageModel\LanguageModels;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Queues the analysis of articles, for the worker of the transport "analyses". Each queued article counts in the metric
 * "article.analysis.queued" of Sentry, by origin: "arrival" for a new article, "catch_up" for an article that a
 * previous analysis missed.
 */
final readonly class ArticleAnalyses
{
    public function __construct(
        private MessageBusInterface $bus,
        private LanguageModels $models,
        private LoggerInterface $logger,
        #[Autowire(service: 'doctrine.dbal.workers_connection')]
        private Connection $queues,
    ) {}

    /**
     * The new articles of a reading, when the analysis of their feed is on.
     *
     * @param list<Uuid> $arrivals
     */
    public function queueArrivals(Feed $feed, array $arrivals): void
    {
        if ($feed->isAnalysisEnabled()) {
            $this->queue($arrivals, AnalysisOrigin::Arrival);
        }
    }

    /**
     * As Readings does: the queues are in the SQLite database of the workers, where one transaction for all the
     * messages saves a wait for the disk on each. A message that fails leaves the others.
     *
     * @param list<Uuid> $articles
     */
    public function queue(array $articles, AnalysisOrigin $origin): void
    {
        if ([] === $articles || !$this->models->isConfigured()) {
            return;
        }

        $queued = 0;
        $this->queues->transactional(function () use ($articles, $origin, &$queued): void {
            foreach ($articles as $article) {
                try {
                    $this->bus->dispatch(new AnalyzeArticle($article->toRfc4122(), $origin));
                    ++$queued;
                } catch (MessengerException $exception) {
                    $this->logger->warning('The analysis of an article did not start.', ['exception' => $exception]);
                }
            }
        });

        if (0 !== $queued) {
            \Sentry\traceMetrics()->count('article.analysis.queued', value: $queued, attributes: [
                'origin' => $origin->value,
            ]);
        }
    }
}
