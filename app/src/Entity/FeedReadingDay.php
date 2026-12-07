<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FeedReadingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The readings of a feed on a day in UTC, and their failures by kind: the history of the readings that the page of
 * the feed shows (App\Feed\Statistics\ReadingHistory). App\Feed\Refresh\ReadingResult counts each reading, the same for
 * all the readers of the feed. A day without a row is a day when RssBase did not read the feed.
 */
#[ORM\Entity(repositoryClass: FeedReadingRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_feed_reading_day', columns: ['feed_id', 'day'])]
class FeedReadingDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feed_reading_day_id')]
    private ?int $id = null;

    /**
     * A plain column rather than a relation, whose foreign key would add an index that uniq_feed_reading_day already
     * covers. SQLite does not enforce the foreign keys here: FeedRepository::eraseForgotten erases the row with its
     * feed.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Column]
    private int $readingCount = 1;

    /**
     * A column for each case of App\Feed\FeedFailure: a new kind of failure needs its own.
     */
    #[ORM\Column(options: ['default' => 0])]
    private int $unreachableCount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $unreadableCount = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $notFoundCount = 0;

    public function __construct(int $feedId, \DateTimeImmutable $day)
    {
        $this->feedId = $feedId;
        $this->day = $day;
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

    public function getReadingCount(): int
    {
        return $this->readingCount;
    }

    public function getUnreachableCount(): int
    {
        return $this->unreachableCount;
    }

    public function getUnreadableCount(): int
    {
        return $this->unreadableCount;
    }

    public function getNotFoundCount(): int
    {
        return $this->notFoundCount;
    }
}
