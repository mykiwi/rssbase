<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalysisPrompt;
use App\Article\Analysis\QueueMissingAnalyses;
use App\Article\Analysis\QueueMissingAnalysesHandler;
use App\Repository\ArticleAnalysisRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;

/**
 * Each hour, the articles of the analyzed feeds that a previous analysis missed go back to the queue.
 */
final class QueueMissingAnalysesTest extends KernelTestCase
{
    use AddsArticles;
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    private const string BLOG = 'https://blog.fake.test/feed.xml';

    private const string OTHER = 'https://other.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        self::resetTheReading();
    }

    public function testTheArticlesOfTheLast48HoursWithoutAnAnalysisOfThisVersionGoBackToTheQueue(): void
    {
        self::addArticles(self::BLOG, count: 1, from: '2026-11-23 10:00', prefix: 'Too old');
        [$analyzed, $older] = self::addArticles(self::BLOG, count: 3, from: '2026-11-24 09:00', prefix: 'Day');
        self::addArticles(self::BLOG, count: 1, from: '2026-11-25 11:30', prefix: 'Too new');
        self::addArticles(self::OTHER, count: 1, from: '2026-11-25 05:00', prefix: 'Not analyzed');
        self::analysis($analyzed, AnalysisPrompt::VERSION);
        self::analysis($older, AnalysisPrompt::VERSION - 1);
        $blog = self::feedAddress(self::BLOG)->recordKey();
        self::service(ArticleAnalysisRepository::class)->turnAnalysis($blog, on: true);

        self::service(QueueMissingAnalysesHandler::class)(new QueueMissingAnalyses());

        static::assertSame(
            ['Day 0', 'Day 1', 'Day 2'],
            self::service(Connection::class)->fetchFirstColumn('SELECT title FROM article JOIN article_analysis USING (article_id) WHERE prompt_version = :version
                ORDER BY title', ['version' => AnalysisPrompt::VERSION]),
        );
        static::assertCount(2, FakeLanguageModels::requests());
        \Sentry\traceMetrics()->flush();
        static::assertSame(2, FakeSentryTransport::counter('article.analysis.queued', ['origin' => 'catch_up']));
    }

    private static function analysis(Uuid $article, int $promptVersion): void
    {
        self::service(Connection::class)
            ->executeStatement(
                "INSERT INTO article_analysis (article_id, feed_id, kind, clickbait, question, model, prompt_version,
                analyzed_at)
            SELECT article_id, feed_id, 'editorial', 0, 0, 'ministral-8b-2512', :version, CURRENT_TIMESTAMP
            FROM article WHERE article_id = :article",
                ['article' => $article->toBinary(), 'version' => $promptVersion],
                ['article' => ParameterType::BINARY],
            );
    }
}
