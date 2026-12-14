<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Feed\FeedFetcher;
use App\Feed\NewAddress\AddressSearch;
use App\Feed\NewAddress\Kinship;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What a search of the site of a feed reads, and how long it may take.
 */
final class AddressSearchBoundsTest extends KernelTestCase
{
    use SearchesTheSite;

    public function testTheFailingAddressIsNeverProposedNorReadAgain(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::page(self::SITE, ['My Blog' => self::FEED]);
        $before = \count(FakeAtProtoNetwork::requests());

        static::assertNull($this->search());
        static::assertNotContains('GET ' . self::FEED, \array_slice(FakeAtProtoNetwork::requests(), $before));
    }

    public function testASearchReadsTwelveDocumentsAtMost(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        $feeds = [];
        foreach (range(start: 1, end: 20) as $number) {
            $feeds["Feed {$number}"] = "https://blog.fake.test/{$number}.xml";
        }
        FakeWeb::page(self::SITE, $feeds);
        $before = \count(FakeAtProtoNetwork::requests());

        $this->search();

        static::assertCount(12, \array_slice(FakeAtProtoNetwork::requests(), $before));
    }

    public function testEachDocumentHasFifteenSecondsAndTheAnnouncedFeedsHaveTheirOwn(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::redirect(self::SITE, to: 'https://blog.fake.test/home', status: 302);
        FakeWeb::page('https://blog.fake.test/home', ['Blog' => 'https://blog.fake.test/new.xml']);
        FakeWeb::redirect('https://blog.fake.test/new.xml', to: 'https://blog.fake.test/new-name.xml', status: 302);
        FakeWeb::feed('https://blog.fake.test/new-name.xml', title: 'Blog', items: [
            self::item('https://blog.fake.test/a'),
        ]);

        $slow = [self::SITE, 'https://blog.fake.test/new.xml'];
        static::assertSame('https://blog.fake.test/new.xml', $this->search($this->slowSearch($slow, seconds: 14)));
        static::assertNull($this->search($this->slowSearch($slow, seconds: 16)));
    }

    public function testTheAddressOfTheSubscriptionsIsNotProposedAfterAPermanentRedirection(): void
    {
        FakeWeb::redirect(self::FEED, to: 'https://blog.fake.test/moved.xml');
        FakeWeb::feed('https://blog.fake.test/moved.xml', title: 'My Blog', items: [self::item(
            'https://blog.fake.test/a',
        )]);
        $this->refresh();
        FakeAtProtoNetwork::publish(
            'https://blog.fake.test/moved.xml',
            body: '',
            status: 404,
            contentType: 'text/html',
        );
        FakeWeb::feed(self::FEED, title: 'My Blog', items: [self::item('https://blog.fake.test/a')]);
        FakeWeb::page(self::SITE, ['My Blog' => self::FEED]);

        static::assertNull($this->search());
    }

    public function testAUsualAddressThatLeadsToAnotherSiteIsNotProposedUnlessTheSiteMovedThere(): void
    {
        $this->readThenLose(['https://blog.fake.test/a']);
        FakeWeb::page(self::SITE);
        FakeWeb::redirect('https://blog.fake.test/feed', to: 'https://elsewhere.fake.test/feed');
        FakeWeb::feed('https://elsewhere.fake.test/feed', title: 'My Blog', items: [self::item(
            'https://blog.fake.test/a',
        )]);
        static::assertNull($this->search());

        FakeWeb::redirect(self::SITE, to: 'https://elsewhere.fake.test/');
        FakeWeb::page('https://elsewhere.fake.test/');
        static::assertSame('https://elsewhere.fake.test/feed', $this->search());
    }

    /**
     * A search whose requests to these addresses answer after this many seconds. The clock of the test moves at each
     * of them: the other requests answer at once, as they would during the slow ones.
     *
     * @param list<string> $slow
     */
    private function slowSearch(array $slow, int $seconds): AddressSearch
    {
        $network = new FakeAtProtoNetwork();
        $clock = $this->clock;
        $client = new MockHttpClient(
            /** @param array<string, mixed> $options */
            static function (string $method, string $url, array $options) use (
                $clock,
                $network,
                $slow,
                $seconds,
            ): MockResponse {
                if (\in_array($url, $slow, strict: true)) {
                    $clock->sleep($seconds);
                }

                return $network($method, $url, $options);
            },
        );

        return new AddressSearch(new FeedFetcher($client), self::service(Kinship::class), $this->clock);
    }
}
