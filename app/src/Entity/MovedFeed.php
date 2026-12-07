<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MovedFeedRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An address that an account left for another one on the screen "Edit": the lists show the articles of the old feed
 * under the subscription to the new one. Part of the read state, which RssBase keeps (vision, principle 1): another
 * reader sees the new address only.
 */
#[ORM\Entity(repositoryClass: MovedFeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_moved_feed_account_from', columns: ['account_id', 'from_feed_id'])]
#[ORM\Index(name: 'idx_moved_feed_account_to', columns: ['account_id', 'to_feed_id'])]
class MovedFeed
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'moved_feed_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'from_feed_id', referencedColumnName: 'feed_id', nullable: false)]
    private Feed $from;

    /**
     * The feed that the account follows now, under its new address.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'to_feed_id', referencedColumnName: 'feed_id', nullable: false)]
    private Feed $to;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $movedAt;

    /**
     * When the beat of each minute found that the account no longer follows the new feed: a day later, the row goes.
     * Written in SQL only (MovedFeedRepository::purge).
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $orphanedAt = null;

    public function __construct(Account $account, Feed $from, Feed $to, \DateTimeImmutable $movedAt)
    {
        $this->account = $account;
        $this->from = $from;
        $this->to = $to;
        $this->movedAt = $movedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getFrom(): Feed
    {
        return $this->from;
    }

    public function getTo(): Feed
    {
        return $this->to;
    }

    public function getMovedAt(): \DateTimeImmutable
    {
        return $this->movedAt;
    }

    public function getOrphanedAt(): ?\DateTimeImmutable
    {
        return $this->orphanedAt;
    }
}
