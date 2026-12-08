<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalysisPrompt;
use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\AnalyzeArticleHandler;
use App\Article\Analysis\LanguageModels;
use App\Article\ArticleBodies;
use App\Repository\ArticleAnalysisRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A reading queues each new article of a feed whose analysis is on, and the worker of the analyses asks a language
 * model what the article is (App\Article\Analysis\). LanguageModelsTest covers the failures of the models.
 */
final class AnalyzeArticleTest extends KernelTestCase
{
    use RefreshesTheFeed;

    private const string ARTICLE = 'https://blog.fake.test/deal';

    public function testANewArticleOfAFeedWhoseAnalysisIsOnIsAnalyzedOnceForAllItsReaders(): void
    {
        self::publishOneArticle('Is this the deal of the year?', self::words(200));
        FakeLanguageModels::answer(LanguageModels::MISTRAL_MODEL, [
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
        static::assertSame(LanguageModels::MISTRAL_MODEL, $analysis['model']);
        static::assertSame(AnalysisPrompt::VERSION, $analysis['prompt_version']);
        static::assertSame('2026-11-25 12:00:00', $analysis['analyzed_at']);

        [$request] = FakeLanguageModels::requests();
        static::assertSame(LanguageModels::MISTRAL_MODEL, $request->string('model'));
        static::assertSame(AnalysisPrompt::responseFormat(), $request->object('response_format')?->all());
        static::assertStringContainsString(
            'Title: Is this the deal of the year?',
            (string) json_encode($request->all()),
        );

        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('article.analysis.queued', ['origin' => 'arrival']));
        static::assertSame(1, FakeSentryTransport::counter('article.analysis', ['result' => 'analyzed']));
        static::assertSame(960, FakeSentryTransport::counter('article.analysis.tokens', ['platform' => 'mistral']));

        // The same version of the prompt has nothing more to say.
        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle(self::articleId()->toRfc4122()));
        static::assertCount(1, FakeLanguageModels::requests());
    }

    public function testAFeedWhoseAnalysisIsOffQueuesNothing(): void
    {
        self::publishOneArticle('A post', self::words(200));

        $this->refresh();

        static::assertCount(1, $this->articles());
        static::assertSame([], FakeLanguageModels::requests());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
    }

    public function testWithoutAKeyOfALanguageModelNothingIsQueued(): void
    {
        $keys = [];
        foreach (['MISTRAL_API_KEY', 'OPENROUTER_API_KEY'] as $key) {
            $keys[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = '';
            $_SERVER[$key] = '';
        }

        try {
            self::ensureKernelShutdown();
            $this->connection = self::service(Connection::class);
            self::publishOneArticle('A post', self::words(200));
            self::turnAnalysis(true);

            $this->refresh();

            static::assertCount(1, $this->articles());
            static::assertSame([], FakeLanguageModels::requests());
        } finally {
            foreach ($keys as $key => $value) {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }

            self::ensureKernelShutdown();
        }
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

    public function testTheWorkerLeavesAloneAnArticleOfAFeedWhoseAnalysisIsOff(): void
    {
        self::publishOneArticle('A post', self::words(200));
        $this->refresh();

        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle(self::articleId()->toRfc4122()));

        static::assertSame([], FakeLanguageModels::requests());
    }

    private static function publishOneArticle(string $title, string $description): void
    {
        FakeWeb::feed(self::FEED, title: 'The Blog', items: [[
            'guid' => 'deal',
            'title' => $title,
            'link' => self::ARTICLE,
            'pubDate' => 'Wed, 25 Nov 2026 09:00:00 GMT',
            'description' => $description,
        ]]);
    }

    private static function turnAnalysis(bool $on): void
    {
        static::assertTrue(
            self::service(ArticleAnalysisRepository::class)->turnAnalysis(self::address()->recordKey(), $on),
        );
    }

    private static function articleId(): Uuid
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article');

        return Uuid::fromBinary((string) $id);
    }

    private static function words(int $count): string
    {
        return implode(' ', array_map(static fn(int $word): string => "word{$word}", range(0, $count - 1)));
    }
}
