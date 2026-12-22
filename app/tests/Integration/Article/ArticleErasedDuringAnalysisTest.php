<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\AnalyzeArticleHandler;
use App\Article\ArticleBodies;
use App\Feed\Refresh\ForgottenFeeds;
use App\Repository\FeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A feed followed in private only may be erased while the worker of the language model fetches the page of one of its
 * articles: the analysis stops, and the file of the feed that its write created again goes, unless the feed came back.
 */
final class ArticleErasedDuringAnalysisTest extends KernelTestCase
{
    use AnalyzesTheFeed;

    public function testAnArticleErasedDuringTheFetchOfItsPageIsNotAnalyzedAndItsFileGoes(): void
    {
        $article = $this->anArticleOfAForgottenFeed();
        self::publishThePage(static function (): void {
            self::service(ForgottenFeeds::class)->erase();
        });

        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle($article->toRfc4122()));

        static::assertSame([], FakeLanguageModels::requests());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM article_analysis'));
        static::assertNull(
            self::service(ArticleBodies::class)->read(self::address()->recordKey(), $article)->fullContent,
        );
    }

    public function testTheFileOfAFeedThatCameBackStays(): void
    {
        $article = $this->anArticleOfAForgottenFeed();
        $back = Uuid::v7();
        self::publishThePage(static function () use ($back): void {
            self::service(ForgottenFeeds::class)->erase();
            self::service(FeedRepository::class)->addMissing([self::address()], new \DateTimeImmutable());
            self::service(ArticleBodies::class)->writeContents(self::address()->recordKey(), [[$back, '<p>Back</p>']]);
        });

        self::service(AnalyzeArticleHandler::class)(new AnalyzeArticle($article->toRfc4122()));

        static::assertSame([], FakeLanguageModels::requests());
        static::assertSame(
            '<p>Back</p>',
            self::service(ArticleBodies::class)->read(self::address()->recordKey(), $back)->content,
        );
    }

    /**
     * Its feed gives a short excerpt, and nobody follows it after a private subscription.
     */
    private function anArticleOfAForgottenFeed(): Uuid
    {
        self::publishOneArticle('A deal', '<p>Read more on the site.</p>');
        $this->refresh();
        self::turnAnalysis(true);
        $this->connection->executeStatement('UPDATE feed SET was_private = 1');

        return self::articleId();
    }

    /**
     * The page of the article, whose answer runs $during before the client reads it.
     */
    private static function publishThePage(\Closure $during): void
    {
        FakeAtProtoNetwork::publish(
            self::ARTICLE,
            (static function () use ($during): \Generator {
                $during();

                yield '<!doctype html><html><head><title>A deal</title></head><body><article><h1>A deal</h1><p>'
                . self::words(200)
                . '</p></article></body></html>';
            })(),
            contentType: 'text/html',
        );
    }
}
