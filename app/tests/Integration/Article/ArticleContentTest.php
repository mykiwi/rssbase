<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ArticleContent;
use App\Tests\GetsServices;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ArticleContentTest extends KernelTestCase
{
    use GetsServices;

    private const string ARTICLE = 'https://blog.fake.test/posts/1';

    #[TestWith(['<p>Hi</p><script>alert(1)</script>', '<p>Hi</p>'])]
    #[TestWith(['<p onclick="alert(1)" onmouseover="steal()">Hi</p>', '<p>Hi</p>'])]
    #[TestWith(['<form action="/login"><input name="password"><button>Go</button></form><p>Hi</p>', '<p>Hi</p>'])]
    #[TestWith(['<p>Hi</p><style>body{display:none}</style>', '<p>Hi</p>'])]
    #[TestWith(['<a href="javascript:alert(1)">Click</a>', '<a target="_blank" rel="noopener noreferrer">Click</a>'])]
    #[TestWith(['<p>Hi</p><img src="javascript:alert(1)">', '<p>Hi</p>'])]
    public function testWhatAPageShouldNotRunOrShowIsRemoved(string $raw, string $html): void
    {
        static::assertSame($html, self::html($raw));
    }

    public function testTheLinksResolveAgainstTheArticleAndOpenInANewTab(): void
    {
        static::assertSame(
            '<p><a href="https://blog.fake.test/posts/2" target="_blank" rel="noopener noreferrer">Next</a></p>',
            self::html('<p><a href="2">Next</a></p>'),
        );
    }

    public function testAnImageGoesThroughTheRelayOfRssBase(): void
    {
        $html = self::html(
            '<picture><source srcset="https://cdn.fake.test/a.avif"><img src="/a.png" srcset="/a-2x.png 2x" alt="A"></picture>',
        );

        static::assertMatchesRegularExpression(
            '~<img src="/images\?[^"]*url&#61;https%3A%2F%2Fblog\.fake\.test%2Fa\.png" alt="A" />~',
            $html,
        );
        static::assertStringNotContainsString('srcset', $html);
        static::assertStringNotContainsString('cdn.fake.test', $html);
    }

    public function testAPlayerOfYouTubeStaysWithoutItsCookiesAndAPlayerOfVimeoStays(): void
    {
        $html = self::html(
            '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ?autoplay=1" onload="x()"></iframe>'
            . '<iframe src="//player.vimeo.com/video/76979871"></iframe>',
        );

        static::assertStringContainsString('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', $html);
        static::assertStringContainsString('src="https://player.vimeo.com/video/76979871"', $html);
        static::assertStringContainsString(
            'sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"',
            $html,
        );
        static::assertStringNotContainsString('onload', $html);
    }

    #[TestWith(['<iframe src="https://video.fake.test/embed/1"></iframe>', 'https://video.fake.test/embed/1'])]
    #[TestWith([
        '<video controls><source src="/media/clip.mp4" type="video/mp4"></video>',
        'https://blog.fake.test/media/clip.mp4',
    ])]
    #[TestWith(['<video src="https://cdn.fake.test/clip.webm"></video>', 'https://cdn.fake.test/clip.webm'])]
    public function testAnotherVideoBecomesALinkToIt(string $raw, string $link): void
    {
        static::assertSame(
            \sprintf('<p><a href="%s" target="_blank" rel="noopener noreferrer">Watch the video</a></p>', $link),
            self::html($raw),
        );
    }

    public function testAContentOfOneMebibyteIsNotCut(): void
    {
        $paragraph = '<p>' . str_repeat('word ', times: 200) . '</p>';
        // 1,041 paragraphs of 1,007 bytes.
        $raw = str_repeat($paragraph, times: 1041);

        static::assertSame($raw, self::html($raw));
    }

    public function testNoContentIsNothing(): void
    {
        static::assertSame('', self::html(null));
        static::assertSame('', self::html(' '));
    }

    private static function html(?string $raw): string
    {
        return self::service(ArticleContent::class)->html($raw, self::ARTICLE);
    }
}
