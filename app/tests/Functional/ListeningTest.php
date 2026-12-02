<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * "Articles" listens on the hub while it waits for the readings that a reader asked for. Otherwise it would wait for an
 * update that never comes.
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

        // The feed was read half an hour ago: the second login asks for no reading.
        $this->client->followRedirects(false);
        $this->signInAndFollow();

        self::assertRouteSame('feeds');
        self::assertSelectorTextSame('[data-test="article-title"]', text: 'A post');
        static::assertSame(
            'live',
            $this->client->getCrawler()->filter('[data-test="articles"]')->attr('data-controller'),
        );
    }

    public function testAnAccountThatFollowsNoFeedDoesNotListen(): void
    {
        $this->signInAndFollow();

        self::assertRouteSame('feeds');
        static::assertSame(
            'live',
            $this->client->getCrawler()->filter('[data-test="articles"]')->attr('data-controller'),
        );
    }
}
