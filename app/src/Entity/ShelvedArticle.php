<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\Shelf;
use App\Repository\ShelvedArticleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An article that an account keeps in "Favorites" or "Read later". A prototype of the interface: RssBase keeps the
 * rows, with no export, until the lexicon of the library holds them. The row keeps the feed and the date of the
 * article, which never change, so that a shelf lists its articles as "Articles" does.
 */
#[ORM\Entity(repositoryClass: ShelvedArticleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_shelved_article_account_shelf_article', columns: [
    'account_id',
    'shelf',
    'article_id',
])]
#[ORM\Index(name: 'idx_shelved_article_account_shelf_published', columns: [
    'account_id',
    'shelf',
    'published_at',
    'article_id',
])]
#[ORM\Index(name: 'idx_shelved_article_article', columns: ['article_id'])]
class ShelvedArticle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'shelved_article_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    #[ORM\Column(length: 16, enumType: Shelf::class)]
    private Shelf $shelf;

    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $publishedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $shelvedAt;

    // The columns of the row, as the repository inserts them.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        Account $account,
        Article $article,
        Shelf $shelf,
        int $feedId,
        \DateTimeImmutable $publishedAt,
        \DateTimeImmutable $shelvedAt,
    ) {
        $this->account = $account;
        $this->article = $article;
        $this->shelf = $shelf;
        $this->feedId = $feedId;
        $this->publishedAt = $publishedAt;
        $this->shelvedAt = $shelvedAt;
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

    public function getShelf(): Shelf
    {
        return $this->shelf;
    }

    public function getFeedId(): int
    {
        return $this->feedId;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getShelvedAt(): \DateTimeImmutable
    {
        return $this->shelvedAt;
    }
}
