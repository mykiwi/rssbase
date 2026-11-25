<?php

declare(strict_types=1);

namespace App\Article\Full;

/**
 * Where the full article stands, as its page shows it to every reader of its feed.
 */
final readonly class FullArticle
{
    /**
     * Seconds after which a request without answer counts as failed: the reader may ask again.
     */
    public const int TIMEOUT = 120;

    public function __construct(
        private ?FullState $state,
        private ?\DateTimeImmutable $requestedAt,
    ) {}

    public function isFetched(): bool
    {
        return FullState::Fetched === $this->state;
    }

    public function isUnderWay(\DateTimeImmutable $now): bool
    {
        return FullState::Requested === $this->state && !$this->hasTimedOut($now);
    }

    public function hasFailed(\DateTimeImmutable $now): bool
    {
        return FullState::Failed === $this->state || FullState::Requested === $this->state && $this->hasTimedOut($now);
    }

    private function hasTimedOut(\DateTimeImmutable $now): bool
    {
        return (
            null === $this->requestedAt
            || $this->requestedAt->getTimestamp() <= ($now->getTimestamp() - self::TIMEOUT)
        );
    }
}
