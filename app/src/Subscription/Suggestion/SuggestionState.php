<?php

declare(strict_types=1);

namespace App\Subscription\Suggestion;

use App\Subscription\Categories;

/**
 * Where the categories suggested to an account for one of its feeds stand (App\Entity\AccountFeed).
 */
final readonly class SuggestionState
{
    /**
     * Days during which the suggestions serve, before a new search replaces them.
     */
    public const int DAYS = 30;

    /**
     * Seconds after which a search without answer counts as failed. The page asks one second later
     * (SuggestedCategories.html.twig), so that a reader waits for 30 seconds at most.
     */
    public const int TIMEOUT = 28;

    /**
     * @param ?list<string> $names      the names that the model gave, valid and in its order: null without a result, and
     *                                  empty when none suits the feed
     * @param int           $categories the categories that the subscription has
     */
    public function __construct(
        private ?array $names,
        private ?\DateTimeImmutable $suggestedAt,
        private ?\DateTimeImmutable $searchedAt,
        private bool $hasArticles,
        private int $categories,
    ) {}

    /**
     * Whether a search makes sense: the subscription has room for a category, and the feed has articles to read.
     */
    public function canSuggest(): bool
    {
        return $this->hasArticles && $this->categories < Categories::MAX;
    }

    /**
     * @return ?list<string> null when there is no result, or an old one: a search is due
     */
    public function names(\DateTimeImmutable $now): ?array
    {
        return null !== $this->suggestedAt && $this->suggestedAt > self::outdated($now) ? $this->names : null;
    }

    /**
     * @return int the seconds left to the search under way, 0 when there is none
     */
    public function secondsLeft(\DateTimeImmutable $now): int
    {
        return null === $this->searchedAt
            ? 0
            : max(0, $this->searchedAt->getTimestamp() - self::expired($now)->getTimestamp());
    }

    /**
     * The suggestions of this date and before serve no more.
     */
    public static function outdated(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d days', self::DAYS));
    }

    /**
     * The searches started at this date and before have failed.
     */
    public static function expired(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d seconds', self::TIMEOUT));
    }
}
