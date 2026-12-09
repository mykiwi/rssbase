<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalyzeArticleHandler;
use App\Article\Analysis\LanguageModels;
use App\Repository\ArticleAnalysisRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * When the model refuses, does not answer, or answers out of the form asked for, the article goes back to the queue,
 * then to the hourly catch-up.
 */
final class LanguageModelsTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testAnAnswerInABlockOfMarkdownIsRead(): void
    {
        FakeLanguageModels::answer(
            LanguageModels::MODEL,
            "```json\n"
            . json_encode([...FakeLanguageModels::EDITORIAL, 'kind' => 'affiliate'], \JSON_THROW_ON_ERROR)
            . "\n```",
        );

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(
            [['kind' => 'affiliate', 'model' => LanguageModels::MODEL]],
            $this->connection->fetchAllAssociative('SELECT kind, model FROM article_analysis'),
        );
        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('article.analysis', [
            'result' => 'analyzed',
            'platform' => 'gemini',
        ]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function answersOutOfTheForm(): iterable
    {
        yield 'a sentence' => ['This article is a deal.'];
        yield 'a JSON string' => ['"promotion"'];
        yield 'a JSON number' => ['42'];
        yield 'JSON null' => ['null'];
    }

    #[DataProvider('answersOutOfTheForm')]
    public function testAnAnswerOutOfTheFormAskedForIsNoAnalysisAndStaysInItsCall(string $answer): void
    {
        FakeLanguageModels::answer(LanguageModels::MODEL, $answer);

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        self::assertTheHandlerDidNotFail();
        $calls = $this->connection->fetchAllAssociative('SELECT status, response, error FROM language_model_call');
        static::assertCount(AnalyzeArticleHandler::ATTEMPTS, $calls);
        foreach ($calls as $call) {
            static::assertSame(200, $call['status']);
            static::assertStringContainsString((string) json_encode($answer), (string) $call['response']);
            static::assertNotNull($call['error']);
        }
    }

    /**
     * @return iterable<string, array{\Closure(): void, ?int}>
     */
    public static function outages(): iterable
    {
        yield 'a refusal' => [
            static fn() => FakeAtProtoNetwork::refuseRequestsTo(
                'generativelanguage.googleapis.com',
                429,
                'RateLimitExceeded',
            ),
            429,
        ];
        yield 'no answer' => [
            static fn() => FakeAtProtoNetwork::makeUnreachable('generativelanguage.googleapis.com'),
            null,
        ];
    }

    /**
     * @param \Closure(): void $outage
     * @param ?int $status the HTTP status of the answer, null when the API does not answer
     */
    #[DataProvider('outages')]
    public function testWhenTheModelDoesNotAnswerTheArticleIsQueuedAgainThenLeftToTheCatchUp(
        \Closure $outage,
        ?int $status,
    ): void {
        $outage();

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        // The transports of the tests handle a message at once: the delays of the retries do not apply.
        static::assertCount(4, FakeLanguageModels::requests());
        // Each attempt keeps its call, with the answer of the API when there is one, and the error.
        static::assertSame(
            array_map(
                static fn(int $attempt): array => [
                    'attempt' => $attempt,
                    'status' => $status,
                    'answered' => null === $status ? 0 : 1,
                    'failed' => 1,
                ],
                range(0, AnalyzeArticleHandler::ATTEMPTS - 1),
            ),
            $this->connection->fetchAllAssociative('SELECT attempt, status, response IS NOT NULL AS answered, error IS NOT NULL AS failed
                FROM language_model_call ORDER BY attempt'),
        );
        \Sentry\traceMetrics()->flush();
        static::assertSame(3, FakeSentryTransport::counter('article.analysis', ['result' => 'retried']));
        static::assertSame(1, FakeSentryTransport::counter('article.analysis', ['result' => 'failed']));
        self::assertTheHandlerDidNotFail();
    }

    /**
     * The transports of the tests handle a message in the request that sends it, and ArticleAnalyses logs a handler
     * that fails rather than failing the reading: the log tells.
     */
    private static function assertTheHandlerDidNotFail(): void
    {
        \Sentry\logger()->flush();
        static::assertNotContains('The analysis of an article did not start.', FakeSentryTransport::logMessages());
    }

    private function refreshAFeedWhoseAnalysisIsOn(): void
    {
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [[
            'guid' => 'post',
            'title' => 'A post',
            'pubDate' => 'Wed, 25 Nov 2026 09:00:00 GMT',
            'description' => str_repeat('A word of the post. ', times: 50),
        ]]);
        self::service(ArticleAnalysisRepository::class)->turnAnalysis(self::address()->recordKey(), on: true);

        $this->refresh();
    }
}
