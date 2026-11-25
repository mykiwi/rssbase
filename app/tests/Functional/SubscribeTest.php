<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SubscribeTest extends WebTestCase
{
    use ResetsRateLimiters;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        $this->signIn();
        $this->client->followRedirects();
    }

    public function testAnAccountWithoutFeedsSeesTheFormAndAnInvitationToSubscribe(): void
    {
        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorExists('form[data-test="subscribe"] input[name="address"]');
        self::assertSelectorTextContains(
            '[data-test="feeds-empty"]',
            text: 'Type the address of a site or of a feed above',
        );
    }

    public function testTheAddressOfAnRssFeedAddsItToTheTopOfMyFeeds(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, key: 'older', value: [
            'feedUrl' => 'https://older.fake.test/feed',
            'title' => 'Older',
            'createdAt' => '2026-11-01T10:00:00.000Z',
        ]);
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog', site: 'https://blog.fake.test/');

        $crawler = $this->subscribe('https://blog.fake.test/feed.xml');

        self::assertRouteSame('subscriptions');
        static::assertSame(
            ['The Blog', 'Older'],
            $crawler->filter('[data-test="feed-title"]')->each(static fn($title): string => $title->text()),
        );
        static::assertSame(
            'https://blog.fake.test/',
            $crawler->filter('[data-test="feed-link"]')->first()->attr('href'),
        );
        $record = FakeRepository::records(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
        )[(FeedAddress::tryFrom('https://blog.fake.test/feed.xml') ?? throw new \LogicException())->recordKey()] ?? [];
        static::assertSame('https://blog.fake.test/feed.xml', $record['feedUrl'] ?? null);
        static::assertSame('The Blog', $record['title'] ?? null);
        static::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/',
            (string) ($record['createdAt'] ?? ''),
        );
    }

    public function testTheAddressOfAnAtomFeedAddsIt(): void
    {
        FakeWeb::atomFeed('https://atom.fake.test/feed', title: 'Atom news', site: 'https://atom.fake.test/');

        $this->subscribe('https://atom.fake.test/feed');

        self::assertSelectorTextSame('[data-test="feed-title"]', text: 'Atom news');
    }

    #[TestWith(['https://blog.fake.test/'])]
    #[TestWith(['  blog.fake.test  '])]
    public function testTheAddressOfASiteWithOneFeedFollowsThatFeed(string $typed): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => '/feed.xml']);
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');

        $this->subscribe($typed);

        static::assertSame(['https://blog.fake.test/feed.xml'], self::followedFeeds());
    }

    public function testASiteWithSeveralFeedsLetsTheUserChooseOne(): void
    {
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => '/posts.xml', 'Comments' => '/comments.xml']);
        FakeWeb::rssFeed('https://blog.fake.test/posts.xml', title: 'Posts');
        FakeWeb::rssFeed('https://blog.fake.test/comments.xml', title: 'Comments');

        $crawler = $this->subscribe('https://blog.fake.test/');

        self::assertSelectorTextSame('h1', text: 'Choose a feed');
        static::assertSame(
            ['Posts', 'Comments'],
            $crawler
                ->filter('form[data-test="choose"] label .font-medium')
                ->each(static fn($title): string => $title->text()),
        );
        $this->client->submitForm('Follow this feed', ['feed' => 'https://blog.fake.test/comments.xml']);

        self::assertRouteSame('subscriptions');
        static::assertSame(['https://blog.fake.test/comments.xml'], self::followedFeeds());
    }
}
