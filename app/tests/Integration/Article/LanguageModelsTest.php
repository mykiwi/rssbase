<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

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
            LanguageModels::OPENROUTER_MODEL,
            "```json\n"
            . json_encode([...FakeLanguageModels::EDITORIAL, 'kind' => 'affiliate'], \JSON_THROW_ON_ERROR)
            . "\n```",
        );

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(
            [['kind' => 'affiliate', 'model' => LanguageModels::OPENROUTER_MODEL]],
            $this->connection->fetchAllAssociative('SELECT kind, model FROM article_analysis'),
        );
        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('article.analysis', [
            'result' => 'analyzed',
            'platform' => 'openrouter',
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
    public function testAnAnswerOutOfTheFormAskedForIsNoAnalysis(string $answer): void
    {
        FakeLanguageModels::answer(LanguageModels::OPENROUTER_MODEL, $answer);

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        self::assertTheHandlerDidNotFail();
    }

    /**
     * @return iterable<string, array{\Closure(): void}>
     */
    public static function outages(): iterable
    {
        yield 'a refusal' => [
            static fn() => FakeAtProtoNetwork::refuseRequestsTo('openrouter.ai', 429, 'RateLimitExceeded'),
        ];
        yield 'no answer' => [static fn() => FakeAtProtoNetwork::makeUnreachable('openrouter.ai')];
    }

    /**
     * @param \Closure(): void $outage
     */
    #[DataProvider('outages')]
    public function testWhenTheModelDoesNotAnswerTheArticleIsQueuedAgainThenLeftToTheCatchUp(\Closure $outage): void
    {
        $outage();

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        // The transports of the tests handle a message at once: the delays of the retries do not apply.
        static::assertCount(4, FakeLanguageModels::requests());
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
