<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed whose last reading failed, as "Subscriptions" and the page of the feed mark it, with the new address that the
 * last search of its site found (App\Feed\NewAddress\).
 */
final readonly class FailingFeed
{
    /**
     * @param ?\DateTimeImmutable $lastSucceededAt null when no reading ever succeeded
     * @param ?FeedAddress        $suggestion      the address of the feed that the last search found
     * @param ?\DateTimeImmutable $searchedAt      null while no search took place
     */
    public function __construct(
        public FeedFailure $failure,
        public ?\DateTimeImmutable $lastSucceededAt,
        public ?FeedAddress $suggestion = null,
        public ?\DateTimeImmutable $searchedAt = null,
    ) {}

    /**
     * From the columns of the table feed, whose dates are in UTC.
     *
     * @return ?self null for a feed whose last reading succeeded
     */
    public static function fromColumns(
        ?string $failure,
        ?string $lastSucceededAt,
        ?string $suggestedUrl,
        ?string $searchedAt,
    ): ?self {
        $failure = FeedFailure::tryFrom($failure ?? '');

        return null === $failure
            ? null
            : new self(
                $failure,
                self::date($lastSucceededAt),
                FeedAddress::tryFrom($suggestedUrl ?? ''),
                self::date($searchedAt),
            );
    }

    /**
     * Whether the last search of the site found no other address.
     */
    public function foundNothing(): bool
    {
        return null !== $this->searchedAt && null === $this->suggestion;
    }

    private static function date(?string $stored): ?\DateTimeImmutable
    {
        return null === $stored ? null : new \DateTimeImmutable($stored, new \DateTimeZone('UTC'));
    }
}
