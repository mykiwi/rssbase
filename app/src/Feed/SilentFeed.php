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
    /** How long a feed that answers stays without a new article before it is silent, in months. */
    public const int MONTHS = 3;

    /**
     * @param ?\DateTimeImmutable $lastArticleDay the day in UTC of its last article, null for a feed that never published
     *                                            one
     */
    public function __construct(
        public ?\DateTimeImmutable $lastArticleDay,
    ) {}

    /**
     * The first day, in UTC, of the days without articles after which a feed is silent: the same day MONTHS months
     * earlier, or the last day of that month when it is shorter. DateTime::modify() would go on into the next month:
     * May 31 minus 3 months gives March 3.
     */
    public static function before(\DateTimeImmutable $now): string
    {
        $today = $now->setTimezone(new \DateTimeZone('UTC'));
        $month = $today->modify(\sprintf('first day of -%d months', self::MONTHS));

        return \sprintf('%s-%02d', $month->format('Y-m'), min((int) $today->format('j'), (int) $month->format('t')));
    }
}
