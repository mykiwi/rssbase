<?php

declare(strict_types=1);

namespace App\Entity;

use App\Feed\FeedFailure;
use App\Repository\FeedRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A feed that RssBase reads, once for all of its readers, and the state of its readings. Its articles are public
 * content of the site, shared by its readers: no data of a user lives here.
 */
// The columns of the table, which its repository reads and writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: FeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_feed_record_key', columns: ['record_key'])]
#[ORM\Index(name: 'idx_feed_next_fetch_at', columns: ['next_fetch_at'])]
class Feed
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feed_id')]
    private ?int $id = null;

    /**
     * The key of App\Feed\FeedAddress::recordKey(), which the subscriptions name, and the address of the page of the
     * feed.
     */
    #[ORM\Column(length: 52)]
    private string $recordKey;

    /**
     * The address to read: the one of the subscriptions, then the one at the end of a permanent redirection.
     */
    #[ORM\Column(length: 2048)]
    private string $url;

    /**
     * The title that the feed announced at its last reading, for an account whose subscription has none.
     */
    #[ORM\Column(length: 512, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $siteUrl = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $iconUrl = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $iconCheckedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $etag = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastModified = null;

    /**
     * The last attempt, failed or not.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFetchedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSucceededAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $nextFetchAt;

    /**
     * Null while the feed answers.
     */
    #[ORM\Column(length: 16, nullable: true, enumType: FeedFailure::class)]
    private ?FeedFailure $failure = null;

    /**
     * The failed readings in a row, which space the next ones.
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $failures = 0;

    public function __construct(string $recordKey, string $url, \DateTimeImmutable $nextFetchAt)
    {
        $this->recordKey = $recordKey;
        $this->url = $url;
        $this->nextFetchAt = $nextFetchAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecordKey(): string
    {
        return $this->recordKey;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getSiteUrl(): ?string
    {
        return $this->siteUrl;
    }

    public function getIconUrl(): ?string
    {
        return $this->iconUrl;
    }

    public function getIconCheckedAt(): ?\DateTimeImmutable
    {
        return $this->iconCheckedAt;
    }

    public function getEtag(): ?string
    {
        return $this->etag;
    }

    public function getLastModified(): ?string
    {
        return $this->lastModified;
    }

    public function getLastFetchedAt(): ?\DateTimeImmutable
    {
        return $this->lastFetchedAt;
    }

    public function getLastSucceededAt(): ?\DateTimeImmutable
    {
        return $this->lastSucceededAt;
    }

    public function getNextFetchAt(): \DateTimeImmutable
    {
        return $this->nextFetchAt;
    }

    public function getFailure(): ?FeedFailure
    {
        return $this->failure;
    }

    public function getFailures(): int
    {
        return $this->failures;
    }
}
