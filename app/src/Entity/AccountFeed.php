<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountFeedRepository;
use App\Subscription\Place;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A feed that an account follows: an index of its subscriptions, in its repository, its library or RssBase, which the
 * lists join to show an account only the articles of its feeds. Those places stay the source: each row is rebuilt from
 * them at each visit, and the rows of an account that has not come back for 30 days are removed.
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

    /**
     * Where the subscription lives: a visit that cannot read a place leaves its rows.
     */
    #[ORM\Column(length: 16, enumType: Place::class, options: ['default' => 'repository'])]
    private Place $place = Place::Repository;

    /**
     * The next reading that records articles of the feed makes none of them unread for the account: an import followed
     * the feed before any reading of it succeeded, and its articles count as older than the subscription.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $skipsBacklog = false;

    /**
     * When the search of categories under way started. The three columns of the suggestions are written in SQL only
     * (App\Repository\AccountFeedSuggestions), and a visit leaves them as they are (AccountFeedRows::write()).
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $categorySearchAt = null;

    /**
     * The categories that a language model suggests to this account for this feed: for this account only, as they follow
     * from its own categories. Erased after 30 days.
     *
     * @var ?list<string>
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $suggestedCategories = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $categoriesSuggestedAt = null;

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

    public function skipsBacklog(): bool
    {
        return $this->skipsBacklog;
    }

    public function getCategorySearchAt(): ?\DateTimeImmutable
    {
        return $this->categorySearchAt;
    }

    /**
     * @return ?list<string>
     */
    public function getSuggestedCategories(): ?array
    {
        return $this->suggestedCategories;
    }

    public function getCategoriesSuggestedAt(): ?\DateTimeImmutable
    {
        return $this->categoriesSuggestedAt;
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

    public function getPlace(): Place
    {
        return $this->place;
    }
}
