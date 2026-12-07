<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FeedStatisticsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The number of articles of a feed on a day in UTC, by the date that orders the lists: the activity calendar of the
 * statistics of the feed (App\Feed\Statistics\FeedStatistics). Derived from the articles, the same for all the readers
 * of the feed. ArticleRepository::record keeps it, App\Feed\Statistics\StatisticsRebuild computes it again.
 */
#[ORM\Entity(repositoryClass: FeedStatisticsRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_feed_day', columns: ['feed_id', 'day'])]
class FeedDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feed_day_id')]
    private ?int $id = null;

    /**
     * A plain column rather than a relation, whose foreign key would add an index that uniq_feed_day already
     * covers. SQLite does not enforce the foreign keys here: FeedRepository::eraseForgotten erases the row with its
     * feed.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    /**
     * Above zero: the row goes when its last article leaves.
     */
    #[ORM\Column]
    private int $articleCount;

    public function __construct(int $feedId, \DateTimeImmutable $day, int $articleCount)
    {
        $this->feedId = $feedId;
        $this->day = $day;
        $this->articleCount = $articleCount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFeedId(): int
    {
        return $this->feedId;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getArticleCount(): int
    {
        return $this->articleCount;
    }
}
