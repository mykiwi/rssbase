<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountFeedRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A feed that an account follows: an index of the subscriptions of its repository, which the lists join to show an
 * account only the articles of its feeds. The repository stays the source: each row is rebuilt from it at each visit,
 * and the rows of an account that has not come back for 30 days are removed.
 */
#[ORM\Entity(repositoryClass: AccountFeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_account_feed', columns: ['account_id', 'feed_id'])]
#[ORM\Index(name: 'idx_account_feed_feed', columns: ['feed_id'])]
class AccountFeed
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'account_feed_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'feed_id', referencedColumnName: 'feed_id', nullable: false)]
    private Feed $feed;

    /**
     * The title of the subscription in the account, which the lists show.
     */
    #[ORM\Column(length: 512, nullable: true)]
    private ?string $title;

    public function __construct(Account $account, Feed $feed, ?string $title)
    {
        $this->account = $account;
        $this->feed = $feed;
        $this->title = $title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getFeed(): Feed
    {
        return $this->feed;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }
}
