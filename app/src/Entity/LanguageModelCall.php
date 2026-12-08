<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\Analysis\AnalysisOrigin;
use App\Repository\LanguageModelCallRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A request of RssBase to a language model about an article (App\Article\Analysis\AnalyzeArticleHandler), answered or
 * not: what RssBase sent, what came back, and how long it took. Every attempt keeps its row, the failed ones too.
 */
// The columns of the table, which its repository writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: LanguageModelCallRepository::class)]
#[ORM\Index(name: 'idx_language_model_call_feed', columns: ['feed_id'])]
class LanguageModelCall
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'language_model_call_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    /**
     * A plain column, as in ArticleAnalysis: FeedRepository::eraseForgotten erases the calls of a feed by it.
     */
    #[ORM\Column(name: 'feed_id')]
    private int $feedId;

    #[ORM\Column(length: 16, enumType: AnalysisOrigin::class)]
    private AnalysisOrigin $origin;

    /**
     * 0 for the first attempt of a message, then 1 to 3 for its retries (AnalyzeArticleHandler::ATTEMPTS).
     */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $attempt;

    #[ORM\Column(length: 128)]
    private string $model;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $promptVersion;

    /**
     * The body of the chat completion as RssBase asked it: the model, the messages (the instructions, then the title,
     * the address and the text of the article) and the options.
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $request;

    /**
     * The HTTP status of the answer; null when the API did not answer.
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $status;

    /**
     * The body of the answer, as the API sent it: the text of the model and its token usage, or the error of the API.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $response;

    /**
     * The class and the message of the error, when the call gave no analysis; null when it gave one.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error;

    /**
     * From the request to the end of the answer, without the wait of the limiter "language_models".
     */
    #[ORM\Column]
    private int $durationMs;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $calledAt;

    /**
     * @param array<string, mixed> $request
     */
    // The columns of the row, as the repository writes them.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        Article $article,
        int $feedId,
        AnalysisOrigin $origin,
        int $attempt,
        string $model,
        int $promptVersion,
        array $request,
        ?int $status,
        ?string $response,
        ?string $error,
        int $durationMs,
        \DateTimeImmutable $calledAt,
    ) {
        $this->article = $article;
        $this->feedId = $feedId;
        $this->origin = $origin;
        $this->attempt = $attempt;
        $this->model = $model;
        $this->promptVersion = $promptVersion;
        $this->request = $request;
        $this->status = $status;
        $this->response = $response;
        $this->error = $error;
        $this->durationMs = $durationMs;
        $this->calledAt = $calledAt;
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

    public function getOrigin(): AnalysisOrigin
    {
        return $this->origin;
    }

    public function getAttempt(): int
    {
        return $this->attempt;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getPromptVersion(): int
    {
        return $this->promptVersion;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRequest(): array
    {
        return $this->request;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function getResponse(): ?string
    {
        return $this->response;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function getCalledAt(): \DateTimeImmutable
    {
        return $this->calledAt;
    }
}
