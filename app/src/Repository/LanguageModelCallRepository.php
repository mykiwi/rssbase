<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\ModelCall;
use App\Entity\LanguageModelCall;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<LanguageModelCall>
 */
final class LanguageModelCallRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LanguageModelCall::class);
    }

    /**
     * Keeps a call to a language model about an article, unless the article was erased meanwhile.
     */
    // The article, the message that asked for its analysis, the call, and when it happened.
    // @mago-expect lint:excessive-parameter-list
    public function record(
        Uuid $article,
        int $feedId,
        AnalyzeArticle $message,
        ModelCall $call,
        int $promptVersion,
        \DateTimeImmutable $calledAt,
    ): void {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                INSERT INTO language_model_call (article_id, feed_id, origin, attempt, model, prompt_version, request,
                    status, response, error, duration_ms, called_at)
                SELECT article_id, :feed, :origin, :attempt, :model, :version, :request, :status, :response, :error,
                    :duration, :called_at
                FROM article WHERE article_id = :article
                SQL, [
                'article' => $article->toBinary(),
                'feed' => $feedId,
                'origin' => $message->origin->value,
                'attempt' => $message->attempt,
                'model' => $call->model,
                'version' => $promptVersion,
                'request' => $call->request,
                'status' => $call->status,
                'response' => $call->response,
                'error' => $call->error,
                'duration' => $call->durationMs,
                'called_at' => $calledAt,
            ], [
                'article' => ParameterType::BINARY,
                'request' => Types::JSON,
                'called_at' => Types::DATETIME_IMMUTABLE,
            ]);
    }
}
