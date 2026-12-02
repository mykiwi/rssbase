<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FeedStateTest extends KernelTestCase
{
    use RefreshesTheFeed;

    public function testAFeedThatFailsIsReadLessOftenAndRecoversAtItsNextReading(): void
    {
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->refresh();
        static::assertSame(['unreachable', 1, '2026-11-25 13:00:00'], $this->failureState());

        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame(['unreachable', 2, '2026-11-25 15:00:01'], $this->failureState());

        FakeAtProtoNetwork::reset();
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'Back']]);
        $this->clock->sleep(7200);
        $this->refresh();

        static::assertSame([null, 0, '2026-11-25 16:00:01'], $this->failureState());
        static::assertSame('2026-11-25 15:00:01', $this->feed()['last_succeeded_at']);
    }

    public function testAFeedThatIsNoFeedIsUnreadableAndAFeedThatIsGoneIsNotFound(): void
    {
        FakeWeb::page(self::FEED);
        $this->refresh();
        static::assertSame('unreadable', $this->failureState()[0]);

        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 410, contentType: 'text/html');
        $this->clock->sleep(3601);
        $this->refresh();
        static::assertSame('not_found', $this->failureState()[0]);
    }

    public function testAFeedReadInTheLastFiveMinutesIsNotReadAgain(): void
    {
        FakeWeb::feed(self::FEED, title: 'Blog', items: [['guid' => 'a', 'title' => 'A']]);
        $this->refresh();
        $this->clock->sleep(299);

        $this->refresh();

        static::assertCount(1, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::FEED, strict: true));
    }

    public function testAnUnchangedFeedIsAskedConditionallyAndKeepsItsArticles(): void
    {
        FakeWeb::feed(
            self::FEED,
            title: 'Blog',
            items: [['guid' => 'a', 'title' => 'A']],
            headers: [
                'last-modified' => 'Wed, 25 Nov 2026 11:00:00 GMT',
            ],
        );
        $this->refresh();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 304, contentType: 'text/html');
        $this->clock->sleep(3601);

        $this->refresh();

        static::assertCount(1, $this->articles());
        static::assertSame('Wed, 25 Nov 2026 11:00:00 GMT', $this->feed()['last_modified']);
        static::assertSame('2026-11-25 13:00:01', $this->feed()['last_succeeded_at']);
        static::assertSame(1, $this->feed()['entry_count']);
    }

    public function testAPermanentRedirectionMovesTheAddressThatIsRead(): void
    {
        FakeWeb::redirect(self::FEED, to: 'https://new.fake.test/feed.xml');
        FakeWeb::feed('https://new.fake.test/feed.xml', title: 'Moved', items: [['guid' => 'a', 'title' => 'A']]);

        $this->refresh();

        static::assertSame('https://new.fake.test/feed.xml', $this->feed()['url']);
        static::assertCount(1, $this->articles());
    }
}
