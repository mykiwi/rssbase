<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * Why an article goes to the queue of the analyses: the metrics of Sentry tell them apart, as the delay of a catch-up
 * says nothing of the delay of the analyses.
 */
enum AnalysisOrigin: string
{
    /**
     * A reading found the article.
     */
    case Arrival = 'arrival';

    /**
     * The hourly catch-up (QueueMissingAnalysesHandler) found the article without an analysis of the current prompt.
     */
    case CatchUp = 'catch_up';
}
