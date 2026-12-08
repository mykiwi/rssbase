<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Repository\ArticleAnalysisRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Queues again the articles of the analyzed feeds that have no analysis, or one of an older version of the prompt:
 * those whose attempts all failed, those of a feed whose analysis was turned on after they came, and those of a
 * quota of a free offer used up for the day. Only the articles of the last 48 hours: an older one is left without
 * analysis. Nor the articles of the last hour, whose first attempts may still be in the queue.
 */
#[AsMessageHandler]
final readonly class QueueMissingAnalysesHandler
{
    public const string OLDEST = '48 hours';

    public const string NEWEST = '1 hour';

    /**
     * The articles of one catch-up: the free offers take about one request per second.
     */
    public const int LIMIT = 500;

    public function __construct(
        private ArticleAnalysisRepository $analyses,
        private ArticleAnalyses $queue,
        private ClockInterface $clock,
    ) {}

    public function __invoke(QueueMissingAnalyses $message): void
    {
        $now = $this->clock->now();
        $this->queue->queue(
            $this->analyses->findMissing(
                $now->modify('-' . self::OLDEST),
                $now->modify('-' . self::NEWEST),
                AnalysisPrompt::VERSION,
                self::LIMIT,
            ),
            'catch_up',
        );
    }
}
