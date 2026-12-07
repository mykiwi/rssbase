<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountFeedCategoryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A category of a feed that an account follows: an index of the "tags" of its subscriptions, rebuilt with the rows of
 * account_feed at each visit, which the lists of a category and their counters join. The subscriptions stay the
 * source.
 */
#[ORM\Entity(repositoryClass: AccountFeedCategoryRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_account_feed_category', columns: ['account_id', 'feed_id', 'folded'])]
#[ORM\Index(name: 'idx_account_feed_category_account_folded', columns: ['account_id', 'folded', 'feed_id'])]
class AccountFeedCategory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'account_feed_category_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'feed_id', referencedColumnName: 'feed_id', nullable: false)]
    private Feed $feed;

    /**
     * The spelling of the record.
     */
    #[ORM\Column(length: 640)]
    private string $name;

    /**
     * The form that makes two names one category (App\Subscription\CategoryName::fold()).
     */
    #[ORM\Column(length: 640)]
    private string $folded;

    public function __construct(Account $account, Feed $feed, string $name, string $folded)
    {
        $this->account = $account;
        $this->feed = $feed;
        $this->name = $name;
        $this->folded = $folded;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function getFolded(): string
    {
        return $this->folded;
    }
}
