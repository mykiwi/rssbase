<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * An article to analyze, on the transport "analyses", which its own worker consumes: a call to a language model takes
 * seconds, and must not delay a reading that a reader waits for.
 */
final readonly class AnalyzeArticle
{
    /**
     * @param string $article the id of the article, as a UUID
     * @param int    $attempt the attempts before this one, which no model answered
     */
    public function __construct(
        public string $article,
        public AnalysisOrigin $origin = AnalysisOrigin::Arrival,
        public int $attempt = 0,
    ) {}
}
