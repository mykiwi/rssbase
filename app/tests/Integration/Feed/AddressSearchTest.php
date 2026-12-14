<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AddressSearchTest extends KernelTestCase
{
    use SearchesTheSite;

    public function testAFeedThatTheSiteAnnouncesWithArticlesAlreadyReceivedIsProposed(): void
    {
        $this->readThenLose(['https://blog.fake.test/a', 'https://blog.fake.test/b']);
        FakeWeb::page(self::SITE, ['Blog' => 'https://blog.fake.test/new/feed.xml']);
        FakeWeb::feed('https://blog.fake.test/new/feed.xml', title: 'Another name', items: [
            self::item('https://blog.fake.test/b'),
            self::item('https://blog.fake.test/c'),
        ]);

        static::assertSame('https://blog.fake.test/new/feed.xml', $this->search());
    }

    public function testAFeedAtAUsualAddressThatNoPageAnnouncesIsProposed(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::page(self::SITE);
        FakeWeb::feed('https://blog.fake.test/feed', title: 'Another name', items: [
            self::item('https://blog.fake.test/a'),
        ]);

        static::assertSame('https://blog.fake.test/feed', $this->search());
    }

    public function testTheSiteOfAFeedOnAHostThatIsGoneAnnouncesTheNewFeed(): void
    {
        $this->readThenLose(['https://www.site.fake.test/a'], site: 'https://www.site.fake.test/');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        FakeWeb::page('https://www.site.fake.test/', ['Site' => 'https://www.site.fake.test/rss']);
        FakeWeb::feed('https://www.site.fake.test/rss', title: 'Site', items: [
            self::item('https://www.site.fake.test/a'),
        ]);

        static::assertSame('https://www.site.fake.test/rss', $this->search());
    }

    public function testASiteThatRedirectsToAnotherHostIsSearchedThere(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::redirect(self::SITE, to: 'https://new.fake.test/');
        FakeWeb::page('https://new.fake.test/', ['Blog' => 'https://new.fake.test/feed.xml']);
        FakeWeb::feed('https://new.fake.test/feed.xml', title: ' my  BLOG ', items: [
            self::item('https://new.fake.test/a'),
        ]);

        static::assertSame('https://new.fake.test/feed.xml', $this->search());
    }

    public function testAFeedOfTheSiteWithoutArticleInCommonNorItsTitleIsNotProposed(): void
    {
        $this->readThenLose(['https://blog.fake.test/a', 'https://blog.fake.test/b']);
        FakeWeb::page(self::SITE, ['Comments' => 'https://blog.fake.test/comments/feed']);
        FakeWeb::feed('https://blog.fake.test/comments/feed', title: 'Comments for My Blog', items: [
            self::item('https://blog.fake.test/a#comment-1'),
            self::item('https://blog.fake.test/b/#comment-2'),
        ]);

        static::assertNull($this->search());
    }

    public function testAFeedWithTheSameTitleIsProposedWithoutArticleInCommon(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::page(self::SITE, ['Everything' => 'https://blog.fake.test/all.xml']);
        FakeWeb::feed('https://blog.fake.test/all.xml', title: 'myblog', items: [
            self::item('https://blog.fake.test/x'),
            self::item('https://blog.fake.test/y'),
        ]);

        static::assertSame('https://blog.fake.test/all.xml', $this->search());
    }

    public function testTheFeedThatSharesTheMostArticlesWinsThenTheSameTitleThenTheFirstAnnounced(): void
    {
        $this->readThenLose(['https://blog.fake.test/a', 'https://blog.fake.test/b']);
        FakeWeb::feed('https://blog.fake.test/first.xml', title: 'First', items: [
            self::item('https://blog.fake.test/a'),
        ]);
        FakeWeb::feed('https://blog.fake.test/titled.xml', title: 'My Blog', items: [
            self::item('https://blog.fake.test/a'),
        ]);
        FakeWeb::feed('https://blog.fake.test/main.xml', title: 'Main', items: [
            self::item('https://blog.fake.test/a'),
            self::item('https://blog.fake.test/b'),
        ]);

        FakeWeb::page(self::SITE, [
            'First' => 'https://blog.fake.test/first.xml',
            'Titled' => 'https://blog.fake.test/titled.xml',
            'Main' => 'https://blog.fake.test/main.xml',
        ]);
        static::assertSame('https://blog.fake.test/main.xml', $this->search());

        FakeWeb::page(self::SITE, [
            'First' => 'https://blog.fake.test/first.xml',
            'Titled' => 'https://blog.fake.test/titled.xml',
        ]);
        static::assertSame('https://blog.fake.test/titled.xml', $this->search());

        FakeWeb::feed('https://blog.fake.test/second.xml', title: 'Second', items: [
            self::item('https://blog.fake.test/b'),
        ]);
        FakeWeb::page(self::SITE, [
            'First' => 'https://blog.fake.test/first.xml',
            'Second' => 'https://blog.fake.test/second.xml',
        ]);
        static::assertSame('https://blog.fake.test/first.xml', $this->search());
    }

    public function testAFeedThatNeverAnsweredGetsTheOnlyFeedThatTheHomePageOfItsHostAnnounces(): void
    {
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 404, contentType: 'text/html');
        $this->refresh();
        FakeWeb::feed('https://blog.fake.test/rss', title: 'Unrelated', items: []);

        FakeWeb::page(self::SITE, ['Blog' => 'https://blog.fake.test/rss']);
        static::assertSame('https://blog.fake.test/rss', $this->search());

        FakeWeb::page(self::SITE, [
            'Blog' => 'https://blog.fake.test/rss',
            'Comments' => 'https://blog.fake.test/comments/rss',
        ]);
        static::assertNull($this->search());

        // The page still announces the failing feed: it announces two.
        FakeWeb::page(self::SITE, ['Blog' => self::FEED, 'Comments' => 'https://blog.fake.test/rss']);
        static::assertNull($this->search());
    }

    public function testTheAddressProposedIsTheOneAtTheEndOfThePermanentRedirections(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::page(self::SITE, ['Blog' => 'https://blog.fake.test/old-name.xml']);
        FakeWeb::redirect('https://blog.fake.test/old-name.xml', to: 'https://blog.fake.test/new-name.xml');
        FakeWeb::feed('https://blog.fake.test/new-name.xml', title: 'Blog', items: [
            self::item('https://blog.fake.test/a'),
        ]);

        static::assertSame('https://blog.fake.test/new-name.xml', $this->search());
    }
}
