<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ArticleAddressTest extends TestCase
{
    private const string POST = 'https://blog.test/2026/a-post';

    #[TestWith(['http://blog.test/2026/a-post'])]
    #[TestWith(['https://blog.test:443/2026/a-post'])]
    #[TestWith(['https://BLOG.test/2026/a-post/#comments'])]
    #[TestWith(['https://blog.test/2026/a-post//'])]
    #[TestWith(['https://blog.test/2026/a-post?utm_source=rss'])]
    #[TestWith(['https://blog.test/2026/a-post?utm_source=rss&utm_medium=feed&utm_campaign=x'])]
    #[TestWith(['https://blog.test/2026/a-post?UTM_Source=rss'])]
    #[TestWith(['https://blog.test/2026/a-post?'])]
    public function testTheseAddressesLeadToTheSameArticle(string $address): void
    {
        static::assertSame(ArticleAddress::keyOf(self::POST), ArticleAddress::keyOf($address));
    }

    public function testTheOtherParametersStayInTheirOrder(): void
    {
        static::assertSame(
            ArticleAddress::keyOf('https://blog.test/?p=3&lang=fr'),
            ArticleAddress::keyOf('https://blog.test/?utm_source=rss&p=3&utm_medium=feed&lang=fr'),
        );
    }

    #[TestWith(['https://blog.test/2026/a-post?id=3'])]
    #[TestWith(['https://blog.test/2026/A-Post'])]
    #[TestWith(['https://blog.test:8443/2026/a-post'])]
    #[TestWith(['https://other.test/2026/a-post'])]
    #[TestWith(['https://blog.test/2026/a-post?utm=rss'])]
    public function testTheseAddressesLeadToAnotherArticle(string $address): void
    {
        static::assertNotSame(ArticleAddress::keyOf(self::POST), ArticleAddress::keyOf($address));
    }

    public function testAnAddressIsComparedAsABrowserOpensIt(): void
    {
        static::assertSame(
            ArticleAddress::keyOf('https://xn--bcher-kva.test/ein%20buch'),
            ArticleAddress::keyOf('https://bücher.test/ein buch'),
        );
    }

    public function testTheKeyHasSixteenBytes(): void
    {
        static::assertSame(16, \strlen(ArticleAddress::keyOf(self::POST) ?? ''));
    }

    #[TestWith([null])]
    #[TestWith(['ftp://blog.test/a-post'])]
    #[TestWith(['mailto:ada@blog.test'])]
    #[TestWith(['https://ada:secret@blog.test/a-post'])]
    #[TestWith(['/2026/a-post'])]
    public function testAnEntryWithoutAnAddressThatTheKeyAcceptsIsTheSameArticleAsNoOther(?string $address): void
    {
        $article = Uuid::v7();

        static::assertNull(ArticleAddress::keyOf($address));
        static::assertSame($article->toBinary(), ArticleAddress::ofEntry($address, $article));
    }

    public function testAnEntryWithAnAddressTakesTheKeyOfItsAddress(): void
    {
        static::assertSame(ArticleAddress::keyOf(self::POST), ArticleAddress::ofEntry(self::POST, Uuid::v7()));
    }
}
