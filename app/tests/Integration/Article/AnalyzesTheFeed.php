<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Repository\ArticleAnalysisRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\Feed\RefreshesTheFeed;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The feed of RefreshesTheFeed with one article, whose analysis a test turns on or off.
 *
 * @require-extends KernelTestCase
 */
trait AnalyzesTheFeed
{
    use RefreshesTheFeed;

    /**
     * Its query holds a token, as the links of some private feeds do.
     */
    private const string ARTICLE = 'https://blog.fake.test/deal?from=rss&token=s3cr3t';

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
