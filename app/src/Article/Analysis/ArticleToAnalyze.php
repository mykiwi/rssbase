<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use App\Article\Full\FullState;

/**
 * An article, with what its analysis needs from its row and its feed.
 */
final readonly class ArticleToAnalyze
{
    /**
     * @param ?int $promptVersion the version of the prompt of its last analysis, null before the first
     */
    // The columns that ArticleAnalysisRepository::findToAnalyze reads.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public int $feedId,
        public string $feedKey,
        public bool $analysisEnabled,
        public string $title,
        public ?string $url,
        public ?FullState $fullState,
        public \DateTimeImmutable $firstSeenAt,
        public ?int $promptVersion,
    ) {}

    public function needsAnalysis(): bool
    {
        return (
            $this->analysisEnabled
            && (null === $this->promptVersion || $this->promptVersion < AnalysisPrompt::VERSION)
        );
    }
}
