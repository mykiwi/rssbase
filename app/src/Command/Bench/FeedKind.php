<?php

declare(strict_types=1);

namespace App\Command\Bench;

/**
 * What a feed of the bench reader publishes, by its index among the feeds of the reader: a few prolific feeds give most
 * of the articles, as news sites and link aggregators do.
 */
enum FeedKind
{
    case Prolific;
    case Active;
    case Regular;
    /** Its last article is more than 3 months old. */
    case Silent;
    /** Its last article is 2 months old. */
    case Quiet;
    case Failing;
    /** It never published an article. */
    case Empty;

    public static function of(int $index): self
    {
        return match ($index % 20) {
            0 => self::Prolific,
            1, 2, 3, 4 => self::Active,
            15, 16 => self::Silent,
            17 => self::Quiet,
            18 => self::Failing,
            19 => self::Empty,
            default => self::Regular,
        };
    }

    public function articles(): int
    {
        return match ($this) {
            self::Prolific => 3000,
            self::Active => 450,
            self::Quiet => 20,
            self::Failing => 200,
            self::Empty => 0,
            self::Regular, self::Silent => 120,
        };
    }

    /**
     * The days between the last article and now.
     */
    public function quietDays(int $index): int
    {
        return match ($this) {
            self::Silent => 100 + (($index * 37) % 300),
            self::Quiet => 60,
            self::Failing => 5,
            default => 0,
        };
    }

    /**
     * The percentage of the articles of the feed that the reader leaves unread.
     */
    public function unreadShare(): int
    {
        return match ($this) {
            self::Prolific => 25,
            self::Active => 15,
            default => 5,
        };
    }
}
