<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\Analysis\ArticleKind;
use App\Repository\ArticleAnalysisRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What a language model read in an article of a feed whose analysis is on (App\Article\Analysis\AnalyzeArticleHandler):
 * public content of a site, the same for all the readers of the feed. A new analysis of the article replaces the row.
 */
// The columns of the table, which its repository writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: ArticleAnalysisRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_article_analysis_article', columns: ['article_id'])]
#[ORM\Index(name: 'idx_article_analysis_feed', columns: ['feed_id'])]
class ArticleAnalysis
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'article_analysis_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    /**
     * A plain column, as in FeedReadingDay: FeedRepository::eraseForgotten erases the analyses of a feed by it.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(length: 16, enumType: ArticleKind::class)]
    private ArticleKind $kind;

    #[ORM\Column]
    private bool $clickbait;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $suggestedTitle;

    #[ORM\Column]
    private bool $question;

    /**
     * Null when the title asks no question, or when the text does not hold the answer.
     */
    #[ORM\Column(length: 1024, nullable: true)]
    private ?string $shortAnswer;

    /**
     * The model that answered, as its platform names it: a failover may have asked another one than the first.
     */
    #[ORM\Column(length: 128)]
    private string $model;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $promptVersion;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $analyzedAt;

    // The columns of the row, as the repository writes them.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        Article $article,
        int $feedId,
        ArticleKind $kind,
        bool $clickbait,
        ?string $suggestedTitle,
        bool $question,
        ?string $shortAnswer,
        string $model,
        int $promptVersion,
        \DateTimeImmutable $analyzedAt,
    ) {
        $this->article = $article;
        $this->feedId = $feedId;
        $this->kind = $kind;
        $this->clickbait = $clickbait;
        $this->suggestedTitle = $suggestedTitle;
        $this->question = $question;
        $this->shortAnswer = $shortAnswer;
        $this->model = $model;
        $this->promptVersion = $promptVersion;
        $this->analyzedAt = $analyzedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function getFeedId(): int
    {
        return $this->feedId;
    }

    public function getKind(): ArticleKind
    {
        return $this->kind;
    }

    public function isClickbait(): bool
    {
        return $this->clickbait;
    }

    public function getSuggestedTitle(): ?string
    {
        return $this->suggestedTitle;
    }

    public function isQuestion(): bool
    {
        return $this->question;
    }

    public function getShortAnswer(): ?string
    {
        return $this->shortAnswer;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getPromptVersion(): int
    {
        return $this->promptVersion;
    }

    public function getAnalyzedAt(): \DateTimeImmutable
    {
        return $this->analyzedAt;
    }
}
