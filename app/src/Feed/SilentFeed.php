<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * A feed that answers but publishes no more: its last reading succeeded, and its last article came more than 3 months
 * ago, or, for a feed that never published one, its first reading that succeeded did. A fact of the feed, the same for
 * all its readers.
 */
final readonly class SilentFeed
{
    /** How long a feed that answers stays without a new article before it is silent. */
    public const string AFTER = '3 months';

    /**
     * @param ?\DateTimeImmutable $lastArticleDay the day in UTC of its last article, null for a feed that never published
     *                                            one
     */
    public function __construct(
        public ?\DateTimeImmutable $lastArticleDay,
    ) {}

    /**
     * The first day, in UTC, of the days without articles after which a feed is silent.
     */
    public static function before(\DateTimeImmutable $now): string
    {
        return $now
            ->setTimezone(new \DateTimeZone('UTC'))
            ->modify('-' . self::AFTER)
            ->format('Y-m-d');
    }
}
