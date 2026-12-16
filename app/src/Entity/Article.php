<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\Full\FullState;
use App\Repository\ArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * The row of an article in the lists. Its content lives in the file of its feed (App\Article\ArticleBodies), out of
 * this database.
 */
// The columns of the table, which its repository reads and writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_article_feed_identity', columns: ['feed_id', 'identity'])]
#[ORM\Index(name: 'idx_article_feed_published', columns: ['feed_id', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_article_address_key', columns: ['address_key'])]
// Partial in the database, WHERE target_key IS NOT NULL: DBAL writes no partial index for SQLite, so the migration
// writes it, and a table rebuilt by a later migration must write it again.
#[ORM\Index(name: 'idx_article_target_key', columns: ['target_key'])]
class Article
{
    /**
     * A UUIDv7, which the address of the article shows.
     */
    #[ORM\Id]
    #[ORM\Column(name: 'article_id', type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'feed_id', referencedColumnName: 'feed_id', nullable: false)]
    private Feed $feed;

    /**
     * The SHA-256 digest of what identifies the entry in its feed (App\Feed\FeedEntry).
     */
    #[ORM\Column(type: Types::BINARY, length: 32)]
    private string $identity;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $url = null;

    /**
     * The article that the entry relays (App\Article\ArticleTarget), the same for every reader. A list shows it instead
     * of the address of the entry only to a reader who puts the feed in the category "aggregator". Null when the
     * address already leads elsewhere, when the content cites no other site, and for the articles of a feed that no
     * reading has caught up yet.
     */
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $targetUrl = null;

    /**
     * The key of the address of the entry (App\Article\ArticleAddress), or its id when the entry has no address that
     * the key accepts. Two copies of an article whose keys are equal make one line for their reader. Null only in the
     * schema, to add the column without copying the table: every row has one.
     */
    #[ORM\Column(type: Types::BINARY, length: 16, nullable: true)]
    private ?string $addressKey = null;

    /**
     * The key of the target, null without a target: the key of the copy for a reader who puts the feed in the category
     * "aggregator".
     */
    #[ORM\Column(type: Types::BINARY, length: 16, nullable: true)]
    private ?string $targetKey = null;

    /**
     * Whether the address of the entry leads to another site than the one of its feed (App\Article\LinkedSite), as the
     * entries of Hacker News do: the copy is then a relay, not the original.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $leavesSite = false;

    #[ORM\Column(length: 512)]
    private string $title;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $author = null;

    /**
     * The date that orders the lists: the publication that the feed announces, or else the first time RssBase saw
     * the article. A new reading never changes it.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $publishedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $firstSeenAt;

    /**
     * Null when the article has no text.
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $readingMinutes = null;

    /**
     * The digest of the content written in the file of the feed: the file is written again only when it changes.
     */
    #[ORM\Column(type: Types::BINARY, length: 16, nullable: true)]
    private ?string $bodyHash = null;

    /**
     * Null until a reader asks for the full article.
     */
    #[ORM\Column(length: 10, nullable: true, enumType: FullState::class)]
    private ?FullState $fullState = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $fullRequestedAt = null;

    /**
     * The feeds that the page of the article announces, else those of the home page of its site, the same for every
     * reader (App\Feed\Announced\AnnouncedFeeds): a list of {url, title}. Null until the worker looks for them, which
     * it does only for an article that leaves the site of a feed that an account puts in the category "aggregator";
     * empty when neither page announces a feed.
     *
     * @var ?list<array{url: string, title: string}>
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $announcedFeeds = null;

    public function __construct(Uuid $id, Feed $feed, string $identity, string $title, \DateTimeImmutable $publishedAt)
    {
        $this->id = $id;
        $this->feed = $feed;
        $this->identity = $identity;
        $this->title = $title;
        $this->publishedAt = $publishedAt;
        $this->firstSeenAt = $publishedAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getFeed(): Feed
    {
        return $this->feed;
    }

    public function getIdentity(): string
    {
        return $this->identity;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getTargetUrl(): ?string
    {
        return $this->targetUrl;
    }

    public function getAddressKey(): ?string
    {
        return $this->addressKey;
    }

    /**
     * @return ?list<array{url: string, title: string}>
     */
    public function getAnnouncedFeeds(): ?array
    {
        return $this->announcedFeeds;
    }

    public function getTargetKey(): ?string
    {
        return $this->targetKey;
    }

    public function leavesSite(): bool
    {
        return $this->leavesSite;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getFirstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function getReadingMinutes(): ?int
    {
        return $this->readingMinutes;
    }

    public function getBodyHash(): ?string
    {
        return $this->bodyHash;
    }

    public function getFullState(): ?FullState
    {
        return $this->fullState;
    }

    public function getFullRequestedAt(): ?\DateTimeImmutable
    {
        return $this->fullRequestedAt;
    }
}
