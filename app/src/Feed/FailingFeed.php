<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed whose last reading failed, as "Subscriptions" marks it.
 */
final readonly class FailingFeed
{
    /**
     * @param ?\DateTimeImmutable $lastSucceededAt null when no reading ever succeeded
     */
    public function __construct(
        public FeedFailure $failure,
        public ?\DateTimeImmutable $lastSucceededAt,
    ) {}
}
