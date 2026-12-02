<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SubscribeFailureTest extends WebTestCase
{
    use ResetsRateLimiters;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
    }

    public function testAnAddressThatDoesNotAnswerKeepsWhatWasTyped(): void
    {
        $this->signIn();

        $this->subscribe('nowhere.fake.test/feed');

        self::assertResponseStatusCodeSame(422);
        self::assertInputValueSame('address', expectedValue: 'nowhere.fake.test/feed');
        self::assertSelectorTextSame(
            '[data-test="subscribe-error"]',
            text: 'This address doesn’t answer. Check it, then try again.',
        );
    }

    public function testAFeedLargerThanTheReaderReadsSaysSoInsteadOfNotAnswering(): void
    {
        $this->signIn();
        FakeAtProtoNetwork::publish(
            'https://big.fake.test/feed.xml',
            body: '<rss version="2.0"><channel><title>Big</title>'
            . str_repeat(' ', times: 2 * 1024 * 1024)
            . '</channel></rss>',
            contentType: 'application/rss+xml',
        );

        $this->subscribe('https://big.fake.test/feed.xml');

        self::assertResponseStatusCodeSame(422);
        self::assertInputValueSame('address', expectedValue: 'https://big.fake.test/feed.xml');
        self::assertSelectorTextSame(
            '[data-test="subscribe-error"]',
            text: 'This feed is too large for RssBase to read.',
        );
    }

    public function testAPageWithoutFeedSaysSoWithAnotherMessage(): void
    {
        $this->signIn();
        FakeWeb::page('https://blog.fake.test/');

        $this->subscribe('https://blog.fake.test/');

        self::assertResponseStatusCodeSame(422);
        self::assertInputValueSame('address', expectedValue: 'https://blog.fake.test/');
        self::assertSelectorTextSame(
            '[data-test="subscribe-error"]',
            text: 'This page has no RSS or Atom feed to follow.',
        );
    }

    #[TestWith(['https://blog.fake.test/feed.xml'])]
    #[TestWith(['http://blog.fake.test/feed.xml'])]
    public function testAFeedAlreadyFollowedIsNotAddedTwice(string $typed): void
    {
        $this->signIn();
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');
        FakeWeb::rssFeed('http://blog.fake.test/feed.xml', title: 'The Blog');
        $this->client->followRedirects();
        $this->subscribe('https://blog.fake.test/feed.xml');
        $this->client->followRedirects(false);

        $this->subscribe($typed);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('[data-test="subscribe-error"]', text: 'You already follow this feed.');
        self::assertSelectorCount(1, selector: '[data-test="feed"]');
        static::assertCount(1, self::followedFeeds());
    }

    public function testAPdsThatDoesNotAnswerSavesNothing(): void
    {
        $this->signIn();
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');
        FakeRepository::failWrite(1);

        $this->subscribe('https://blog.fake.test/feed.xml');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains(
            '[data-test="subscribe-error"]',
            text: 'Your account doesn’t answer right now',
        );
        static::assertSame([], self::followedFeeds());
    }

    public function testAWriteThatThePdsRefusesAsksForTheApprovalAgain(): void
    {
        // Every access token expires at once: the PDS refuses them, even refreshed.
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $this->signIn();
        FakeWeb::rssFeed('https://blog.fake.test/feed.xml', title: 'The Blog');

        $this->subscribe('https://blog.fake.test/feed.xml');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorNotExists('form[data-test="subscribe"]');
        self::assertSelectorExists('[data-test="no-write"] button[data-test="reauthorize"]');
        self::assertSelectorTextContains('[data-test="reauthorize-error"]', text: 'Approve RssBase again');
    }

    public function testAnAccountWithoutTheWritePermissionSeesItsFeedsWithoutTheForm(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, key: 'known', value: [
            'feedUrl' => 'https://known.fake.test/feed',
            'title' => 'Known',
            'createdAt' => '2026-11-01T10:00:00Z',
        ]);
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');

        self::assertSelectorNotExists('form[data-test="subscribe"]');
        self::assertSelectorTextContains('[data-test="no-write"]', text: 'RssBase can’t save your subscriptions');
        self::assertSelectorExists('[data-test="no-write"] button[data-test="reauthorize"]');
        self::assertSelectorTextSame('[data-test="feed-title"]', text: 'Known');
        self::assertSelectorNotExists('[data-test="unsubscribe"]');
        self::assertSelectorNotExists('[data-test="toggle-visibility"]');

        $this->client->request('POST', uri: '/subscriptions', parameters: [
            'address' => 'https://blog.fake.test/feed.xml',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAChosenAddressThatIsNotAFeedIsRefused(): void
    {
        $this->signIn();
        FakeWeb::page('https://blog.fake.test/', feeds: ['Posts' => '/posts.xml', 'Comments' => '/comments.xml']);
        FakeWeb::page('https://blog.fake.test/posts.xml');
        $this->subscribe('https://blog.fake.test/');

        $this->client->submitForm('Follow this feed', ['feed' => 'https://blog.fake.test/posts.xml']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame(
            '[data-test="subscribe-error"]',
            text: 'This page has no RSS or Atom feed to follow.',
        );
    }

    public function testFeedsThatCannotBeReadSayIt(): void
    {
        $this->signIn();
        FakeAtProtoNetwork::refuseRequestsTo('pds.fake.test', status: 503, error: 'ServiceUnavailable');

        $this->client->request('GET', uri: '/subscriptions');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="feeds-unavailable"]', text: 'Your feeds can’t be read right now');
    }
}
