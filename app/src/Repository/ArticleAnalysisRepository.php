<?php

declare(strict_types=1);

namespace App\Repository;

use App\Article\Analysis\AnalysisAnswer;
use App\Article\Analysis\ArticleToAnalyze;
use App\Article\Full\FullState;
use App\Entity\ArticleAnalysis;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ArticleAnalysis>
 */
final class ArticleAnalysisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ArticleAnalysis::class);
    }

    /**
     * Turns on or off the analysis of the new articles of a feed by a language model.
     *
     * @return bool false when RssBase does not know the feed
     */
    public function turnAnalysis(string $recordKey, bool $on): bool
    {
        $known = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                'UPDATE feed SET analysis_enabled = :on WHERE record_key = :key RETURNING feed_id',
                [
                    'on' => $on,
                    'key' => $recordKey,
                ],
                ['on' => ParameterType::BOOLEAN],
            );

        return false !== $known;
    }

    /**
     * @return ?bool null when RssBase does not know the feed
     */
    public function isAnalysisOn(string $recordKey): ?bool
    {
        $on = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne('SELECT analysis_enabled FROM feed WHERE record_key = :key', ['key' => $recordKey]);

        return false === $on ? null : 1 === (int) $on;
    }

    public function findToAnalyze(Uuid $article): ?ArticleToAnalyze
    {
        $row = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAssociative(<<<'SQL'
                SELECT article.feed_id, feed.record_key, feed.analysis_enabled, article.title, article.url,
                    article.full_state, article.first_seen_at, article_analysis.prompt_version
                FROM article
                JOIN feed ON feed.feed_id = article.feed_id
                LEFT JOIN article_analysis ON article_analysis.article_id = article.article_id
                WHERE article.article_id = :id
                SQL, ['id' => $article->toBinary()], ['id' => ParameterType::BINARY]);
        if (false === $row) {
            return null;
        }

        /** @var array{feed_id: int, record_key: string, analysis_enabled: int, title: string, url: ?string, full_state: ?string, first_seen_at: string, prompt_version: ?int} $row */
        return new ArticleToAnalyze(
            (int) $row['feed_id'],
            $row['record_key'],
            1 === (int) $row['analysis_enabled'],
            $row['title'],
            $row['url'],
            null === $row['full_state'] ? null : FullState::tryFrom($row['full_state']),
            new \DateTimeImmutable($row['first_seen_at']),
            null === $row['prompt_version'] ? null : (int) $row['prompt_version'],
        );
    }

    /**
     * The articles of the analyzed feeds first seen in this window, without an analysis of this version of the prompt,
     * the oldest first. CROSS JOIN keeps SQLite on the few analyzed feeds, then on the index of the articles of each:
     * with bound parameters and without statistics, it would read the whole table of the articles instead (74 ms for
     * 400,000 articles, against 1 ms).
     *
     * @return list<Uuid>
     */
    public function findMissing(\DateTimeImmutable $from, \DateTimeImmutable $to, int $promptVersion, int $limit): array
    {
        /** @var list<string> $ids */
        $ids = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchFirstColumn(<<<'SQL'
                SELECT article.article_id
                FROM feed
                CROSS JOIN article ON article.feed_id = feed.feed_id
                LEFT JOIN article_analysis ON article_analysis.article_id = article.article_id
                WHERE feed.analysis_enabled = 1
                    AND article.first_seen_at >= :from AND article.first_seen_at < :to
                    AND (article_analysis.article_id IS NULL OR article_analysis.prompt_version < :version)
                ORDER BY article.first_seen_at
                LIMIT :limit
                SQL, [
                'from' => $from,
                'to' => $to,
                'version' => $promptVersion,
                'limit' => $limit,
            ], ['from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE, 'limit' => Types::INTEGER]);

        return array_map(Uuid::fromBinary(...), $ids);
    }

    public function articleExists(Uuid $article): bool
    {
        return false !== $this
            ->getEntityManager()
            ->getConnection()
            ->fetchOne(
                'SELECT 1 FROM article WHERE article_id = :id',
                ['id' => $article->toBinary()],
                ['id' => ParameterType::BINARY],
            );
    }

    /**
     * Writes the analysis of an article, in the place of the one before. An article erased meanwhile gets none: SQLite
     * does not enforce the foreign keys here, and nothing would erase the row.
     */
    // The article, the answer and the model that gave it, the version of the prompt, and when.
    // @mago-expect lint:excessive-parameter-list
    public function save(
        Uuid $article,
        int $feedId,
        AnalysisAnswer $answer,
        string $model,
        int $promptVersion,
        \DateTimeImmutable $now,
    ): void {
        $this
            ->getEntityManager()
            ->getConnection()
            ->executeStatement(<<<'SQL'
                INSERT INTO article_analysis (article_id, feed_id, kind, clickbait, suggested_title, question,
                    short_answer, model, prompt_version, analyzed_at)
                SELECT article_id, :feed, :kind, :clickbait, :title, :question, :answer, :model, :version, :now
                FROM article WHERE article_id = :article
                ON CONFLICT (article_id) DO UPDATE SET
                    kind = excluded.kind,
                    clickbait = excluded.clickbait,
                    suggested_title = excluded.suggested_title,
                    question = excluded.question,
                    short_answer = excluded.short_answer,
                    model = excluded.model,
                    prompt_version = excluded.prompt_version,
                    analyzed_at = excluded.analyzed_at
                SQL, [
                'article' => $article->toBinary(),
                'feed' => $feedId,
                'kind' => $answer->kind->value,
                'clickbait' => $answer->clickbait,
                'title' => $answer->suggestedTitle,
                'question' => $answer->question,
                'answer' => $answer->shortAnswer,
                'model' => $model,
                'version' => $promptVersion,
                'now' => $now,
            ], [
                'article' => ParameterType::BINARY,
                'clickbait' => ParameterType::BOOLEAN,
                'question' => ParameterType::BOOLEAN,
                'now' => Types::DATETIME_IMMUTABLE,
            ]);
    }
}
