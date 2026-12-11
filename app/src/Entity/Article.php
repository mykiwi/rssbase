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
