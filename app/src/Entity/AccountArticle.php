<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The state of an article for an account, and the copy that its lists show. The copies of an article are the articles
 * of the feeds that the account follows whose key for the account is the same (App\Repository\ArticleCopy): one row
 * for all of them, so that reading one copy reads them all. A row lives while it holds a state: unread, read, or on a
 * shelf. Without a row, the article came before the subscription. Unread and read never go together.
 *
 * The lists page on the copy shown, whose feed, date and number of other copies the row keeps, through partial
 * indexes that hold the rows of one list each: WHERE unread = 1 for the unread articles and the counts by feed,
 * read_at IS NOT NULL for the history, favorite_at IS NOT NULL and later_at IS NOT NULL for the shelves, and unread = 1
 * AND other_copies > 0 for the articles of several feeds. The articles read by the date of their copy shown, with its
 * feed, count the articles received in a period (App\Repository\ReceivedArticles), those of before_subscription = 0
 * only: read_at is in that index too, as SQLite reads the row for a column of the WHERE of a partial index that is not
 * equal to a constant. DBAL writes no partial index for SQLite: the migration writes them, and a table rebuilt by a
 * later migration must write them again.
 */
// The columns of the table, which its repositories read and write in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: AccountArticleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_account_article_account_key', columns: ['account_id', 'address_key'])]
#[ORM\Index(name: 'idx_account_article_unread', columns: ['account_id', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_account_article_unread_feed', columns: ['account_id', 'feed_id'])]
#[ORM\Index(name: 'idx_account_article_unread_copies', columns: ['account_id'])]
#[ORM\Index(name: 'idx_account_article_read', columns: ['account_id', 'read_at', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_account_article_read_published', columns: ['account_id', 'published_at', 'feed_id', 'read_at'])]
#[ORM\Index(name: 'idx_account_article_favorites', columns: ['account_id', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_account_article_later', columns: ['account_id', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_account_article_article', columns: ['article_id'])]
class AccountArticle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'account_article_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    /**
     * The key of the article for the account (App\Entity\Article::$addressKey, or its target key for a feed that the
     * account puts in the category "aggregator").
     */
    #[ORM\Column(type: Types::BINARY, length: 16)]
    private string $addressKey;

    /**
     * The copy shown. SQLite does not enforce the foreign keys here: the erasure of a forgotten feed deletes the rows
     * explicitly (App\Repository\FeedRepository).
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    /**
     * The feed of the copy shown, for the counts by feed.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    /**
     * The date of the copy shown, which orders the lists.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $publishedAt;

    /**
     * The other copies in the feeds that the account follows: the N of "+N sources".
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $otherCopies = 0;

    /**
     * The feeds of the index that have a copy, a JSON list of their ids, when the row has other copies: the counts by
     * feed and by category, and the list of a category, read it instead of looking for the copies.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $copyFeeds = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $unread = false;

    /**
     * The rowid of the article of the copy that created the row, kept when the copy shown changes: a list holds the
     * rows that arrived up to the last article when it showed (App\Repository\ArrivedArticles).
     */
    #[ORM\Column]
    private int $arrival;

    /**
     * The first reading, which orders the history. The same for all the articles of a page marked as read at once.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    /**
     * Whether the row came from an article older than the subscription, that the account opened or put on a shelf: it
     * never arrived in the feeds of the account, and does not count as received. An arrival of a copy unsets it.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $beforeSubscription = false;

    /**
     * The entry in "Favorites", a prototype of the interface: RssBase keeps it, with no export, until the lexicon of
     * the library holds it.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $favoriteAt = null;

    /**
     * The entry in "Read later", a prototype like "Favorites".
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $laterAt = null;

    public function __construct(Account $account, string $addressKey, Article $article, int $arrival)
    {
        $this->account = $account;
        $this->addressKey = $addressKey;
        $this->article = $article;
        $this->feedId = $article->getFeed()->getId() ?? throw new \LogicException('The feed is not stored.');
        $this->publishedAt = $article->getPublishedAt();
        $this->arrival = $arrival;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getAddressKey(): string
    {
        return $this->addressKey;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function getFeedId(): int
    {
        return $this->feedId;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getOtherCopies(): int
    {
        return $this->otherCopies;
    }

    public function getCopyFeeds(): ?string
    {
        return $this->copyFeeds;
    }

    public function isUnread(): bool
    {
        return $this->unread;
    }

    public function getArrival(): int
    {
        return $this->arrival;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function isBeforeSubscription(): bool
    {
        return $this->beforeSubscription;
    }

    public function getFavoriteAt(): ?\DateTimeImmutable
    {
        return $this->favoriteAt;
    }

    public function getLaterAt(): ?\DateTimeImmutable
    {
        return $this->laterAt;
    }
}
