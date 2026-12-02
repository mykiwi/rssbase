<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UnreadArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An article that an account has not read. An article of a followed feed is unread, read (App\Entity\ReadArticle), or
 * older than the subscription when neither row exists. The row keeps the feed and the date of the article, which
 * never change, so that the list of the unread articles and the counters read this table alone.
 */
#[ORM\Entity(repositoryClass: UnreadArticleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_unread_article_account_article', columns: ['account_id', 'article_id'])]
#[ORM\Index(name: 'idx_unread_article_account_published', columns: ['account_id', 'published_at', 'article_id'])]
#[ORM\Index(name: 'idx_unread_article_account_feed', columns: ['account_id', 'feed_id'])]
#[ORM\Index(name: 'idx_unread_article_feed', columns: ['feed_id'])]
class UnreadArticle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'unread_article_id')]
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

    public function __construct(Account $account, Article $article, int $feedId, \DateTimeImmutable $publishedAt)
    {
        $this->account = $account;
        $this->article = $article;
        $this->feedId = $feedId;
        $this->publishedAt = $publishedAt;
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
}
