<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\AnalyzeArticleHandler;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Nothing is analyzed, nor queued, for a feed whose analysis is off, with the switch ARTICLE_ANALYSIS at 0, or without
 * the key of a language model.
 */
final class AnalysisSwitchesTest extends KernelTestCase
{
    use AnalyzesTheFeed;

    public function testAFeedWhoseAnalysisIsOffQueuesNothing(): void
    {
        self::publishOneArticle('A post', self::words(200));

        $this->refresh();

        static::assertCount(1, $this->articles());
        \Sentry\traceMetrics()->flush();
        static::assertSame(0, FakeSentryTransport::counter('article.analysis.queued'));
        static::assertSame([], FakeLanguageModels::requests());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function switchedOff(): iterable
    {
        yield 'the switch at 0' => [['ARTICLE_ANALYSIS' => '0']];
        yield 'no key' => [['MISTRAL_API_KEY' => '', 'OPENROUTER_API_KEY' => '']];
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('switchedOff')]
    public function testSwitchedOffNothingIsQueued(array $environment): void
    {
        $kept = [];
        foreach ($environment as $name => $value) {
            $kept[$name] = $_ENV[$name] ?? null;
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        try {
            self::ensureKernelShutdown();
            $this->connection = self::service(Connection::class);
            self::publishOneArticle('A post', self::words(200));
            self::turnAnalysis(true);

            $this->refresh();

            static::assertCount(1, $this->articles());
            \Sentry\traceMetrics()->flush();
            static::assertSame(0, FakeSentryTransport::counter('article.analysis.queued'));
            static::assertSame([], FakeLanguageModels::requests());
        } finally {
            foreach ($kept as $name => $value) {
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }

            self::ensureKernelShutdown();
        }
    }

    public function testTheWorkerLeavesAloneAnArticleOfAFeedWhoseAnalysisIsOff(): void
    {
        self::publishOneArticle('A post', self::words(200));
        $this->refresh();

        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle(self::articleId()->toRfc4122()));

        static::assertSame([], FakeLanguageModels::requests());
    }
}
