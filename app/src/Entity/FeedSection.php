<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The number of articles of a feed in a site and a section of its addresses (App\Feed\Statistics\ArticleSections),
 * with the date of the oldest: the sections of the statistics of the feed. Derived from the articles, the same for
 * all the readers of the feed. ArticleRepository::record keeps it, App\Feed\Statistics\StatisticsRebuild computes it
 * again.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_feed_section', columns: ['feed_id', 'site', 'path'])]
class FeedSection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feed_section_id')]
    private ?int $id = null;

    /**
     * A plain column rather than a relation, whose foreign key would add an index that uniq_feed_section already
     * covers. SQLite does not enforce the foreign keys here: FeedRepository::eraseForgotten erases the row with its
     * feed.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    /**
     * The host without "www.", or '' for the articles without a web address.
     */
    #[ORM\Column(length: 253)]
    private string $site;

    /**
     * A section, "/sport/tennis-de-table/", or '' for all the articles of the site.
     */
    #[ORM\Column(length: 2048)]
    private string $path;

    /**
     * Above zero: the row goes when its last article leaves.
     */
    #[ORM\Column]
    private int $articleCount;

    /**
     * The oldest date of the articles counted, which never goes forward when one leaves.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $firstPublishedAt;

    public function __construct(
        int $feedId,
        string $site,
        string $path,
        int $articleCount,
        \DateTimeImmutable $firstPublishedAt,
    ) {
        $this->feedId = $feedId;
        $this->site = $site;
        $this->path = $path;
        $this->articleCount = $articleCount;
        $this->firstPublishedAt = $firstPublishedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFeedId(): int
    {
        return $this->feedId;
    }

    public function getSite(): string
    {
        return $this->site;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getArticleCount(): int
    {
        return $this->articleCount;
    }

    public function getFirstPublishedAt(): \DateTimeImmutable
    {
        return $this->firstPublishedAt;
    }
}
