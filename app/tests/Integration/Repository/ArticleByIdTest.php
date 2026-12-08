<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Article;
use App\Entity\ArticleAnalysis;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The ORM finds an article by its UUID, which SQLite keeps as a BLOB: the pages of EasyAdmin load the article of a
 * call or of an analysis this way.
 */
final class ArticleByIdTest extends KernelTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;

    protected function setUp(): void
    {
        self::bootKernel();
        self::resetTheReading();
    }

    public function testTheOrmFindsAnArticleByItsId(): void
    {
        [$id] = self::addArticles('https://blog.fake.test/feed.xml', count: 1, from: '2026-12-01 10:00');
        $entities = self::service(EntityManagerInterface::class);

        $article = $entities->find(Article::class, $id);

        static::assertInstanceOf(Article::class, $article);
        static::assertSame('Article 0', $article->getTitle());
        static::assertSame([], $entities->getRepository(ArticleAnalysis::class)->findBy(['article' => $article]));
    }
}
