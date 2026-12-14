<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The address of a subscription, changed on the screen "Edit": the subscription moves to the feed of the new address,
 * with its title, its categories, its visibility and its date.
 */
final class EditAddressTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string OLD = 'https://letters.fake.test/feed.xml';
    private const string NEW = 'https://newsletter.fake.test/rss';

    private const array VALUE = [
        'feedUrl' => self::OLD,
        'title' => 'Letters',
        'customTitle' => 'My letters',
        'tags' => ['Paid'],
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::NEW, title: 'The newsletter', site: 'https://newsletter.fake.test/');
    }

    public function testANewAddressMovesTheSubscriptionWithItsTitleItsCategoriesAndItsDate(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        $this->signIn();

        $this->save(self::OLD, ['address' => self::NEW, 'title' => 'My letters', 'categories' => ['Paid']]);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEW));
        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame([self::key(self::NEW)], array_keys($records));
        static::assertSame([self::NEW, 'The newsletter', 'My letters', ['Paid'], '2026-11-20T10:00:00.000Z'], [
            $records[self::key(self::NEW)]['feedUrl'] ?? null,
            $records[self::key(self::NEW)]['title'] ?? null,
            $records[self::key(self::NEW)]['customTitle'] ?? null,
            $records[self::key(self::NEW)]['tags'] ?? null,
            $records[self::key(self::NEW)]['createdAt'] ?? null,
        ]);
        static::assertSame('My letters', $this->client->followRedirect()->filter('h1[data-test="feed-title"]')->text());
    }

    public function testAnArticleOfTheOldAddressOpensWithItsContent(): void
    {
        FakeWeb::feed(self::OLD, title: 'Letters', items: [[
            'guid' => 'letter-1',
            'title' => 'An old letter',
            'link' => 'https://letters.fake.test/1',
            'description' => '<p>The content of the old letter</p>',
        ]]);
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        $this->signIn();
        $this->client->request('GET', '/feeds');

        $this->save(self::OLD, ['address' => self::NEW]);
        $page = $this->client->followRedirect();
        $this->client->click(
            $page
                ->filter('[data-test="article-title"]')
                ->reduce(static fn(Crawler $title): bool => 'An old letter' === $title->text())
                ->link(),
        );

        static::assertSame(
            'The content of the old letter',
            $this->client->getCrawler()->filter('[data-test="article-content"]')->text(),
        );
    }

    public function testAPublicSubscriptionMovesToItsNewAddressInPrivateAtOnce(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        $this->signIn();

        $this->save(self::OLD, ['address' => self::NEW, 'visibility' => 'private']);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEW));
        static::assertSame(
            [self::key(self::NEW)],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAPrivateSubscriptionStaysPrivateAtItsNewAddress(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        $this->signIn();

        $this->save(self::OLD, ['address' => self::NEW, 'visibility' => 'private']);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEW));
        static::assertSame(
            [self::key(self::NEW)],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testTheAddressOfAnotherFollowedFeedProposesAMergeAndAnotherFormOfTheSameFeedChangesNothing(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::NEW), [
            'feedUrl' => self::NEW,
            'createdAt' => '2026-11-01T10:00:00.000Z',
        ]);
        FakeWeb::rssFeed(self::OLD, title: 'Letters');
        $this->signIn();

        $this->save(self::OLD, ['address' => self::NEW]);
        static::assertResponseIsSuccessful();
        static::assertSame(
            'You already follow this feed',
            $this->client->getCrawler()->filter('[data-test="edit-merge"] h2')->text(),
        );
        static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->save(self::OLD, ['address' => 'https://Letters.fake.test:443/feed.xml', 'title' => 'My letters']);
        static::assertResponseRedirects('/feeds/' . self::key(self::OLD));
        static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testASiteWithSeveralFeedsAsksWhichOne(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        FakeWeb::page('https://newsletter.fake.test/', feeds: ['Posts' => '/rss', 'Comments' => '/comments.xml']);
        $this->signIn();

        $this->save(self::OLD, ['address' => 'newsletter.fake.test', 'categories' => ['Paid', 'News']]);
        static::assertCount(2, $this->client->getCrawler()->filter('[data-test="candidate"]'));

        $this->client->submitForm('Use this feed', ['feed' => self::NEW]);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEW));
        static::assertSame(
            ['News', 'Paid'],
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key(
                self::NEW,
            )]['tags'] ?? null,
        );
    }

    public function testAnAddressWithoutFeedIsRefused(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::OLD), self::VALUE);
        FakeWeb::page('https://nothing.fake.test/');
        $this->signIn();

        $this->save(self::OLD, ['address' => 'https://nothing.fake.test/']);

        static::assertResponseStatusCodeSame(422);
        static::assertSame(
            [self::key(self::OLD)],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function save(string $feed, array $fields): void
    {
        $this->client->request('GET', '/feeds/' . self::key($feed) . '/edit');
        $form = $this->client->getCrawler()->filter('[data-test="edit"]')->form();
        $this->client->request('POST', $form->getUri(), [
            '_csrf_token' => $this->client
                ->getCrawler()
                ->filter('[data-test="edit"] [name="_csrf_token"]')
                ->attr('value'),
            'title' => '',
            'address' => $feed,
            'categories' => [],
            'visibility' => 'public',
            ...$fields,
        ]);
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }
}
