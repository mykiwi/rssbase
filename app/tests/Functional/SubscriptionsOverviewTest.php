<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * What "Subscriptions" says of the feeds as a whole: the silent feeds, for an account without categories.
 */
final class SubscriptionsOverviewTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        $this->signIn();
        $this->client->followRedirects();
    }

    public function testSilentKeepsTheFeedsThatAnswerWithoutAnArticleFor3MonthsButNotAFailingOne(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-09-01 09:00:00'));
        $this->follow([
            'Old' => 'Mon, 10 Aug 2026 09:00:00 GMT',
            'Empty' => null,
            'Fine' => 'Thu, 10 Dec 2026 09:00:00 GMT',
            'Down' => 'Thu, 20 Aug 2026 09:00:00 GMT',
        ]);
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="subscriptions-filter"]');

        $clock->sleep(104 * 86_400);
        FakeAtProtoNetwork::makeUnreachable('down.fake.test');
        $this->client->request('GET', uri: '/subscriptions');
        static::assertSame(['All', 'Failing (1)', 'Silent (2)'], $this->texts('[data-test="subscriptions-filter"] a'));
        static::assertSame(
            ['Empty' => 'No articles', 'Old' => 'No articles since August 10, 2026'],
            $this->silentLines(),
        );

        $this->client->clickLink('Silent (2)');

        self::assertSelectorTextSame('[data-test="filter-silent"][aria-current="page"]', text: 'Silent (2)');
        self::assertSelectorNotExists('[data-test="filter-all"][aria-current="page"]');
        static::assertSame(['Empty', 'Old'], $this->texts('[data-test="feed-title"]'));
    }

    /**
     * Alice follows these feeds, of https://<title>.fake.test/, which publish one article each, or none.
     *
     * @param array<string, ?string> $feeds the date of the article of each feed, by its title
     */
    private function follow(array $feeds): void
    {
        foreach ($feeds as $title => $date) {
            $site = 'https://' . strtolower($title) . '.fake.test/';
            $address = FeedAddress::tryFrom("{$site}feed.xml") ?? throw new \LogicException();
            FakeWeb::feed(
                $address->value,
                title: $title,
                items: null === $date
                    ? []
                    : [[
                        'guid' => "{$title} 1",
                        'title' => "{$title} 1",
                        'link' => "{$site}1",
                        'pubDate' => $date,
                    ]],
                site: $site,
            );
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $address->recordKey(), [
                'feedUrl' => $address->value,
                'title' => $title,
                'createdAt' => '2026-09-01T08:00:00.000Z',
            ]);
        }
    }

    /**
     * @return array<string, string> what the line of each silent feed says, by its title
     */
    private function silentLines(): array
    {
        $lines = [];
        $this->client
            ->getCrawler()
            ->filter('[data-test="feed"]')
            ->each(static function (Crawler $line) use (&$lines): void {
                $silent = $line->filter('[data-test="feed-silent"]');
                if ($silent->count() > 0) {
                    $lines[$line->filter('[data-test="feed-title"]')->text()] = $silent->text();
                }
            });
        ksort($lines);

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return $this->client
            ->getCrawler()
            ->filter($selector)
            ->each(static fn(Crawler $node): string => $node->text());
    }
}
