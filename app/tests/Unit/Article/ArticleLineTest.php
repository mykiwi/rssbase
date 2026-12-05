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

    private static function lineOf(?string $url): ArticleLine
    {
        return new ArticleLine(
            new ListCursor(new \DateTimeImmutable('2026-12-03 07:00:00'), Uuid::v7()),
            title: 'A post',
            url: $url,
            readingMinutes: null,
            feed: new FeedOfLine(key: 'blog', title: 'The Blog', iconUrl: null),
            state: ReadingState::Unread,
            favorite: false,
            later: false,
        );
    }
}
