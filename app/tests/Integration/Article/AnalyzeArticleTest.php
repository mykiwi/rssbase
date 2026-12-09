<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalysisPrompt;
use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\AnalyzeArticleHandler;
use App\Article\Analysis\LanguageModels;
use App\Article\ArticleBodies;
use App\AtProto\JsonObject;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A reading queues each new article of a feed whose analysis is on, and the worker of the analyses asks a language
 * model what the article is (App\Article\Analysis\). LanguageModelsTest covers the failures of the models.
 */
final class AnalyzeArticleTest extends KernelTestCase
{
    use AnalyzesTheFeed;

    public function testANewArticleOfAFeedWhoseAnalysisIsOnIsAnalyzedOnceForAllItsReaders(): void
    {
        self::publishOneArticle('Is this the deal of the year?', self::words(200));
        FakeLanguageModels::answer(LanguageModels::MODEL, [
            'kind' => 'promotion',
            'clickbait' => true,
            'suggested_title' => 'A robot vacuum at 199 euros',
            'question' => true,
            'short_answer' => 'Yes, for a week.',
        ]);
        self::turnAnalysis(true);

        $this->refresh();

        $analysis = $this->connection->fetchAssociative('SELECT * FROM article_analysis');
        static::assertIsArray($analysis);
        static::assertSame('promotion', $analysis['kind']);
        static::assertSame(1, $analysis['clickbait']);
        static::assertSame('A robot vacuum at 199 euros', $analysis['suggested_title']);
        static::assertSame(1, $analysis['question']);
        static::assertSame('Yes, for a week.', $analysis['short_answer']);
        static::assertSame(LanguageModels::MODEL, $analysis['model']);
        static::assertSame(AnalysisPrompt::VERSION, $analysis['prompt_version']);
        static::assertSame('2026-11-25 12:00:00', $analysis['analyzed_at']);

        static::assertSame([LanguageModels::MODEL], FakeLanguageModels::models());
        [$request] = FakeLanguageModels::requests();
        $config = $request->object('generationConfig');
        static::assertNotNull($config);
        static::assertSame('application/json', $config->string('responseMimeType'));
        static::assertSame(
            ['kind', 'clickbait', 'suggested_title', 'question', 'short_answer'],
            $config->object('responseJsonSchema')?->strings('required'),
        );
        static::assertSame(400, $config->int('maxOutputTokens'));
        static::assertSame('minimal', $config->object('thinkingConfig')?->string('thinkingLevel'));
        $prompt = (string) json_encode($request->all(), \JSON_UNESCAPED_SLASHES);
        static::assertStringContainsString('Title: Is this the deal of the year?', $prompt);
        static::assertStringContainsString('Address: https://blog.fake.test/deal\\n', $prompt);
        static::assertStringNotContainsString('s3cr3t', $prompt);

        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('article.analysis.queued', ['origin' => 'arrival']));
        static::assertSame(1, FakeSentryTransport::counter('article.analysis', [
            'result' => 'analyzed',
            'origin' => 'arrival',
        ]));
        static::assertSame(960, FakeSentryTransport::counter('article.analysis.tokens', ['platform' => 'gemini']));

        // The same version of the prompt has nothing more to say.
        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle(self::articleId()->toRfc4122()));
        static::assertCount(1, FakeLanguageModels::requests());
    }

    public function testTheCallKeepsWhatRssBaseSentWhatTheModelAnsweredAndHowLongItTook(): void
    {
        self::publishOneArticle('Is this the deal of the year?', self::words(200));
        FakeLanguageModels::answer(LanguageModels::MODEL, [
            ...FakeLanguageModels::EDITORIAL,
            'kind' => 'promotion',
        ]);
        self::turnAnalysis(true);

        $this->refresh();

        $call = $this->connection->fetchAssociative(
            'SELECT language_model_call.*, feed.record_key FROM language_model_call JOIN feed USING (feed_id)',
        );
        static::assertIsArray($call);
        static::assertSame(self::articleId()->toBinary(), $call['article_id']);
        static::assertSame(self::address()->recordKey(), $call['record_key']);
        static::assertSame(['arrival', 0], [$call['origin'], $call['attempt']]);
        static::assertSame(LanguageModels::MODEL, $call['model']);
        static::assertSame(AnalysisPrompt::VERSION, $call['prompt_version']);
        static::assertSame('2026-11-25 12:00:00', $call['called_at']);

        // The messages kept are the ones the API received: the instructions, then the article.
        [$sent] = FakeLanguageModels::requests();
        $request = JsonObject::fromJson((string) $call['request']);
        $messages = $request->objects('messages');
        static::assertSame(
            ['system', 'user'],
            array_map(static fn(JsonObject $message): ?string => $message->string('role'), $messages),
        );
        static::assertSame(
            [self::text($sent->object('system_instruction')), self::text($sent->objects('contents')[0] ?? null)],
            array_map(static fn(JsonObject $message): ?string => $message->string('content'), $messages),
        );
        static::assertStringContainsString(
            'Title: Is this the deal of the year?',
            (string) $messages[1]->string('content'),
        );
        static::assertSame(LanguageModels::MODEL, $request->string('model'));
        static::assertSame(AnalysisPrompt::responseFormat(), $request->object('response_format')?->all());
        static::assertSame(0.2, $request->all()['temperature']);

        static::assertSame(200, $call['status']);
        $candidate = JsonObject::fromJson((string) $call['response'])->objects('candidates')[0] ?? null;
        $content = self::text($candidate?->object('content'));
        static::assertSame('promotion', JsonObject::fromJson((string) $content)->string('kind'));
        static::assertNull($call['error']);
        static::assertIsInt($call['duration_ms']);
        static::assertGreaterThanOrEqual(0, $call['duration_ms']);
    }

    public function testAnExcerptBringsTheFullArticleWhichStaysForItsReaders(): void
    {
        self::publishOneArticle('A deal', '<p>Read more on the site.</p>');
        FakeAtProtoNetwork::publish(
            self::ARTICLE,
            '<!doctype html><html><head><title>A deal</title></head><body><nav>Menu</nav><article><h1>A deal</h1><p>'
            . self::words(200)
            . '</p></article></body></html>',
            contentType: 'text/html',
        );
        self::turnAnalysis(true);

        $this->refresh();

        [$article] = $this->articles();
        static::assertSame('fetched', $article['full_state']);
        $body = self::service(ArticleBodies::class)->read(self::address()->recordKey(), self::articleId());
        static::assertStringContainsString('word199', (string) $body->fullContent);
        static::assertStringContainsString('word199', (string) json_encode(FakeLanguageModels::requests()[0]->all()));
    }

    public function testAPageThatDoesNotAnswerLeavesTheExcerptAndTheStateOfTheArticle(): void
    {
        self::publishOneArticle('A deal', '<p>Read more on the site.</p>');
        self::turnAnalysis(true);

        $this->refresh();

        [$article] = $this->articles();
        static::assertNull($article['full_state']);
        static::assertStringContainsString(
            'Read more on the site.',
            (string) json_encode(FakeLanguageModels::requests()[0]->all()),
        );
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
    }

    /**
     * The text of the first part of a content of the Gemini API.
     */
    private static function text(?JsonObject $content): ?string
    {
        return ($content?->objects('parts')[0] ?? null)?->string('text');
    }
}
