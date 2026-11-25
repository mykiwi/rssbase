<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * "Articles" listens on the hub while it waits for something: the readings that a reader asked for, or the import of
 * an account that follows no feed yet. Otherwise it would wait for an update that never comes.
 */
final class ListeningTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use SignsInToRead;

    public function testAnAccountWhoseFeedsWereReadRecentlyDoesNotListen(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [['guid' => '1', 'title' => 'A post']]);
        $this->signInAndFollow();
        $clock->sleep(1800);
        $this->client->getCookieJar()->clear();

        // The login opens the window of the import, which finds the subscriptions of the account and imports nothing.
        $this->client->followRedirects(false);
        $this->signInAndFollow();

        self::assertRouteSame('feeds');
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'A post');
        static::assertSame(
            'live',
            $this->client->getCrawler()->filter('[data-test="articles"]')->attr('data-controller'),
        );
    }

    public function testAnAccountThatFollowsNoFeedYetListensForItsImport(): void
    {
        $this->signInAndFollow();

        self::assertRouteSame('feeds');
        static::assertSame(
            'account-listener live',
            $this->client->getCrawler()->filter('[data-test="articles"]')->attr('data-controller'),
        );
    }
}
