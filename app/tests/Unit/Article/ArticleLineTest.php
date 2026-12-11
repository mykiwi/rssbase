<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleLine;
use App\Article\FeedOfLine;
use App\Article\ListCursor;
use App\Article\ReadingState;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ArticleLineTest extends TestCase
{
    #[TestWith(['https://blog.test/2026/12/a-post#comments', '/2026/12/a-post'])]
    #[TestWith(['https://blog.test/?p=3', '/?p=3'])]
    #[TestWith(['https://blog.test', '/'])]
    #[TestWith(['https://blog.test/caf%C3%A9', '/café'])]
    #[TestWith(['https:///nowhere', null])]
    #[TestWith([null, null])]
    public function testThePathIsTheAddressAfterItsHostWithoutItsFragment(?string $url, ?string $path): void
    {
        static::assertSame($path, self::lineOf($url)->path());
    }

    #[TestWith(['https://www.blog.test/a', 'https://www.blog.test'])]
    #[TestWith(['http://blog.test:8080/a?p=3', 'http://blog.test:8080'])]
    #[TestWith(['/a-relative-path', null])]
    #[TestWith([null, null])]
    public function testTheOriginKeepsTheSchemeTheHostAndThePortAsWritten(?string $url, ?string $origin): void
    {
        static::assertSame($origin, self::lineOf($url)->origin());
    }

    #[TestWith(['https://www.elsewhere.test/a', 'https://www.elsewhere.test', 'elsewhere.test'])]
    #[TestWith(['http://elsewhere.test:8080/a', 'http://elsewhere.test:8080', 'elsewhere.test'])]
    #[TestWith(['https://bücher.test/a', 'https://xn--bcher-kva.test', 'bücher.test'])]
    #[TestWith(['https://news.blog.test/a', 'https://news.blog.test', 'news.blog.test'])]
    #[TestWith(['https://blog.test/a', null, null])]
    #[TestWith(['http://www.blog.test/a', null, null])]
    #[TestWith(['/a-relative-path', null, null])]
    #[TestWith(['mailto:ada@elsewhere.test', null, null])]
    #[TestWith([null, null, null])]
    public function testAnArticleOnAnotherSiteThanItsFeedNamesThatSite(
        ?string $url,
        ?string $origin,
        ?string $name,
    ): void {
        $site = self::lineOf($url)->linkedSite();

        static::assertSame($origin, $site?->origin);
        static::assertSame($name, $site?->name);
    }

    public function testATargetReplacesTheAddressAndTheEntryKeepsItsSite(): void
    {
        $line = self::lineOf('https://www.blog.test/relay', 'https://elsewhere.test/story?p=1');

        static::assertSame('https://elsewhere.test/story?p=1', $line->address());
        static::assertSame('/story?p=1', $line->path());
        static::assertSame('https://elsewhere.test', $line->origin());
        static::assertSame('elsewhere.test', $line->linkedSite()?->name);
        static::assertSame('blog.test', $line->entrySite());
    }

    #[TestWith(['https://blog.test/a', null, 'https://blog.test/a'])]
    #[TestWith([null, 'https://elsewhere.test/story', 'https://elsewhere.test/story'])]
    #[TestWith([null, null, null])]
    public function testWithoutTargetOrWithoutEntryAddressNoEntryIsNamed(
        ?string $url,
        ?string $target,
        ?string $address,
    ): void {
        $line = self::lineOf($url, $target);

        static::assertSame($address, $line->address());
        static::assertNull($line->entrySite());
    }

    private static function lineOf(?string $url, ?string $target = null): ArticleLine
    {
        return new ArticleLine(
            new ListCursor(new \DateTimeImmutable('2026-12-03 07:00:00'), Uuid::v7()),
            title: 'A post',
            url: $url,
            target: $target,
            readingMinutes: null,
            feed: new FeedOfLine(key: 'blog', title: 'The Blog', iconUrl: null, site: 'https://blog.test/'),
            state: ReadingState::Unread,
            favorite: false,
            later: false,
        );
    }
}
