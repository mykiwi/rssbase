<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\LanguageModels;
use App\AtProto\JsonObject;
use App\Repository\ArticleAnalysisRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Mistral answers first, OpenRouter when Mistral refuses, does not answer, or answers out of the form asked for. When
 * no model answers, the article goes back to the queue, then to the hourly catch-up.
 */
final class LanguageModelsTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testWhenMistralRefusesOpenRouterAnswers(): void
    {
        FakeAtProtoNetwork::refuseRequestsTo('api.mistral.ai', 429, 'RateLimitExceeded');

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(
            [LanguageModels::OPENROUTER_MODEL],
            $this->connection->fetchFirstColumn('SELECT model FROM article_analysis'),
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
    public function testAnAnswerOutOfTheFormAskedForGoesToTheNextModel(string $answer): void
    {
        FakeLanguageModels::answer(LanguageModels::MISTRAL_MODEL, $answer);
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
        self::assertTheHandlerDidNotFail();
    }

    public function testWhenNoModelAnswersTheArticleIsQueuedAgainThenLeftToTheCatchUp(): void
    {
        FakeAtProtoNetwork::refuseRequestsTo('api.mistral.ai', 503, 'Unavailable');
        FakeAtProtoNetwork::makeUnreachable('openrouter.ai');

        $this->refreshAFeedWhoseAnalysisIsOn();

        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        // The transports of the tests handle a message at once: the delays of the retries do not apply.
        static::assertCount(4, array_filter(
            FakeLanguageModels::requests(),
            static fn(JsonObject $request): bool => LanguageModels::MISTRAL_MODEL === $request->string('model'),
        ));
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
