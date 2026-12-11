<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleTarget;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ArticleTargetTest extends TestCase
{
    /**
     * The site of the channel "Important Dev News", as tg.i-c-a.su gives it.
     */
    private const string CHANNEL = 'https://t.me/s/important_stories_alert_hacknews';

    /**
     * The content of its entry 5759, whose text Telegram turns into a relative link "1.1.1.1".
     */
    private const string CLOUDFLARE = <<<'HTML'
        <br/>Cloudflare&apos;s forced withdrawal of <a href="1.1.1.1">1.1.1.1</a> from Belgium:<br><a href="https://blog.cloudflare.com/1111-withdrawal-from-belgium/">https://blog.cloudflare.com/1111-withdrawal-from-belgium/</a><br/><br/><blockquote cite="https://blog.cloudflare.com/1111-withdrawal-from-belgium"><cite><b>Cloudflare Blog</b></cite></br><b>Cloudflare’s forced withdrawal of 1.1.1.1 from Belgium</b></br>On January 2, 2027, as a result of a recent court order, Cloudflare will stop offering its public DNS resolver 1.1.1.1 to users in Belgium.</br><img src="https://tg.i-c-a.su/media/important_stories_alert_hacknews/5759/preview/thumb.jpeg" style="max-width:100%"/></blockquote>
        HTML;

    public function testTheTargetOfAnEntryOfTheChannelSkipsTheRelativeLinkToTheChannel(): void
    {
        static::assertSame('https://blog.cloudflare.com/1111-withdrawal-from-belgium/', ArticleTarget::of(
            'https://t.me/important_stories_alert_hacknews/5759',
            self::CLOUDFLARE,
            self::CHANNEL,
        ));
    }

    #[TestWith(['<a href="https://a.test/1">a</a> <a href="https://b.test/2">b</a>', 'https://a.test/1'])]
    #[TestWith(['<p>Read <a href="/about">about</a>, then <a href="https://a.test/1">a</a></p>', 'https://a.test/1'])]
    #[TestWith(['<a href="https://www.blog.test/other">ours</a><a href="http://a.test/">a</a>', 'http://a.test/'])]
    #[TestWith([
        '<a href="mailto:ada@a.test">mail</a><a href="javascript:go()">go</a><a href="tel:+33">call</a>',
        null,
    ])]
    #[TestWith(['<a href="ftp://a.test/file">file</a>', null])]
    #[TestWith(['<a name="top">no address</a><a href="  https://a.test/1  ">a</a>', 'https://a.test/1'])]
    #[TestWith(['<a href="https://bücher.test/buch">buch</a>', 'https://xn--bcher-kva.test/buch'])]
    #[TestWith(['<p>No link, only <img src="https://a.test/i.png"> an image.</p>', null])]
    #[TestWith(['', null])]
    #[TestWith([null, null])]
    public function testTheTargetIsTheFirstWebLinkOfTheContentToAnotherSite(?string $content, ?string $target): void
    {
        static::assertSame($target, ArticleTarget::of('https://blog.test/a-post', $content, 'https://blog.test/'));
    }

    public function testAnEntryThatLeadsElsewhereKeepsItsAddressEvenWhenItsContentCitesAnotherSite(): void
    {
        static::assertNull(ArticleTarget::of(
            'https://news.test/story',
            '<a href="https://a.test/1">a</a>',
            'https://blog.test/',
        ));
    }

    public function testTheLinksOfAnEntryWithoutAddressResolveOnTheSiteOfTheFeed(): void
    {
        static::assertSame('https://a.test/1', ArticleTarget::of(
            null,
            '<a href="/about">about</a><a href="https://a.test/1">a</a>',
            'https://blog.test/',
        ));
    }
}
