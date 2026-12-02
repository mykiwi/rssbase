<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ReadArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An article that an account read, which the history lists, the last read first. Like App\Entity\UnreadArticle, the
 * row keeps the feed and the date of the article.
 */
#[ORM\Entity(repositoryClass: ReadArticleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_read_article_account_article', columns: ['account_id', 'article_id'])]
#[ORM\Index(name: 'idx_read_article_account_read', columns: ['account_id', 'read_at', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_read_article_feed', columns: ['feed_id'])]
class ReadArticle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'read_article_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $publishedAt;

    /**
     * The same for all the articles of a page marked as read at once. Opening the article again keeps it.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $readAt;

    public function __construct(
        Account $account,
        Article $article,
        int $feedId,
        \DateTimeImmutable $publishedAt,
        \DateTimeImmutable $readAt,
    ) {
        $this->account = $account;
        $this->article = $article;
        $this->feedId = $feedId;
        $this->publishedAt = $publishedAt;
        $this->readAt = $readAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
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

    public function getReadAt(): \DateTimeImmutable
    {
        return $this->readAt;
    }
}
