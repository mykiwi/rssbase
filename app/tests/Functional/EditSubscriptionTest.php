<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The screen "Edit" of a subscription: its title, its categories, its visibility, and "Unsubscribe".
 */
final class EditSubscriptionTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    private const array VALUE = [
        'feedUrl' => self::FEED,
        'title' => 'Letters',
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testTheScreenOfAFollowedFeedOpensFromItsPageAndFromSubscriptions(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            ...self::VALUE,
            'customTitle' => 'My letters',
            'tags' => ['Paid'],
        ]);
        $this->signIn();

        $feedPage = $this->client->request('GET', '/feeds/' . self::key());
        $subscriptions = $this->client->request('GET', '/subscriptions');
        $edit = $this->client->request('GET', '/feeds/' . self::key() . '/edit');

        $path = '/feeds/' . self::key() . '/edit';
        static::assertSame($path, $feedPage->filter('[data-test="edit-feed-link"]')->attr('href'));
        static::assertSame($path, $subscriptions->filter('[data-test="edit-link"]')->attr('href'));
        static::assertSame(
            ['Paid'],
            $subscriptions
                ->filter('[data-test="feed-category"]')
                ->each(static fn($category): string => $category->text()),
        );
        static::assertSame('My letters', $edit->filter('[data-test="edit-title"]')->attr('value'));
        static::assertSame('Letters', $edit->filter('[data-test="edit-title"]')->attr('placeholder'));
        static::assertSame(
            ['Paid'],
            $edit->filter(
                '[data-categories-field-target="list"] input',
            )->each(static fn($box): string => (string) $box->attr('value')),
        );
        static::assertNotNull($edit->filter('[data-test="edit-public"]')->attr('checked'));
        static::assertCount(1, $edit->filter('[data-test="categories-public"]'));

        $other = FeedAddress::tryFrom('https://unknown.fake.test/feed.xml') ?? throw new \LogicException();
        $this->client->request('GET', '/feeds/' . $other->recordKey() . '/edit');
        static::assertResponseStatusCodeSame(404);
    }

    public function testSavingWritesTheTitleAndTheCategoriesWithTheSpellingOfTheAccount(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        $other = FeedAddress::tryFrom('https://other.fake.test/feed.xml') ?? throw new \LogicException();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $other->recordKey(), [
            'feedUrl' => $other->value,
            'tags' => ['Sport'],
            'createdAt' => '2026-11-01T10:00:00.000Z',
        ]);
        $this->signIn();

        $this->save(['title' => '  My   letters ', 'categories' => ['sport', 'Paid', '', 'paid']]);

        static::assertResponseRedirects('/feeds/' . self::key());
        $record = self::record();
        static::assertSame('My letters', $record['customTitle'] ?? null);
        static::assertSame(['Paid', 'Sport'], $record['tags'] ?? null);
        static::assertSame('Letters', $record['title'] ?? null);
        $page = $this->client->followRedirect();
        static::assertSame('My letters', $page->filter('h1[data-test="feed-title"]')->text());
    }

    public function testAnEmptyTitleShowsTheTitleOfTheFeedAgain(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            ...self::VALUE,
            'customTitle' => 'My letters',
        ]);
        $this->signIn();

        $this->save(['title' => ' ']);

        static::assertArrayNotHasKey('customTitle', self::record());
        static::assertSame('Letters', $this->client->followRedirect()->filter('h1[data-test="feed-title"]')->text());
    }

    public function testMoreThanTenCategoriesOrALongOneAreRefusedAndNothingIsWritten(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        $this->signIn();

        $this->save(['categories' => array_map(static fn(int $n): string => "C{$n}", range(start: 1, end: 11))]);
        static::assertResponseStatusCodeSame(422);
        static::assertSame(
            'A subscription has 10 categories at most.',
            $this->client->getCrawler()->filter('[data-test="edit-error"]')->text(),
        );

        $this->save(['categories' => [str_repeat('a', times: 65)]]);
        static::assertResponseStatusCodeSame(422);
        static::assertSame(self::VALUE, self::record());
    }

    public function testMakingASubscriptionPublicShowsItsAddressAndItsCategoriesFirst(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            ...self::VALUE,
            'note' => 'Written by another client',
        ]);
        $this->signIn();
        $edit = $this->client->request('GET', '/feeds/' . self::key() . '/edit');
        static::assertNotNull($edit->filter('[data-test="edit-private"]')->attr('checked'));

        $this->save(['visibility' => 'public', 'title' => 'My letters', 'categories' => ['Paid', 'News']]);

        $confirm = $this->client->getCrawler();
        static::assertSame(self::FEED, $confirm->filter('[data-test="confirm-address"]')->text());
        static::assertSame(
            'Its categories become public too: News, Paid',
            $confirm->filter('[data-test="confirm-categories"]')->text(),
        );
        static::assertSame(
            'Its title becomes public too: My letters',
            $confirm->filter('[data-test="confirm-title"]')->text(),
        );
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->client->submitForm('Make public');

        static::assertResponseRedirects('/feeds/' . self::key());
        static::assertSame(['News', 'Paid'], self::record()['tags'] ?? null);
        static::assertArrayNotHasKey('note', self::record());
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testUnsubscribingLeadsToSubscriptionsWithItsUndo(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        $this->signIn();
        $this->client->request('GET', '/feeds/' . self::key() . '/edit');

        $this->client->submitForm('Unsubscribe');

        static::assertResponseRedirects('/subscriptions');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        $page = $this->client->followRedirect();
        static::assertSame(
            'Unsubscribed from Letters',
            $page->filter('[data-test="unsubscribed"] [data-slot="alert-description"]')->text(),
        );
        static::assertCount(1, $page->filter('[data-test="unsubscribed"] [data-test="undo"]'));
    }

    /**
     * Sends the form of the screen as a browser does, with the fields that a test gives.
     *
     * @param array<string, mixed> $fields
     */
    private function save(array $fields): void
    {
        $this->client->request('GET', '/feeds/' . self::key() . '/edit');
        $form = $this->client->getCrawler()->filter('[data-test="edit"]')->form();
        $this->client->request('POST', $form->getUri(), [
            '_csrf_token' => $this->client
                ->getCrawler()
                ->filter('[data-test="edit"] [name="_csrf_token"]')
                ->attr('value'),
            'title' => '',
            'categories' => [],
            'visibility' => 'public',
            ...$fields,
        ]);
    }

    /**
     * @return array<array-key, mixed> the public record of the feed
     */
    private static function record(): array
    {
        return FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key()] ?? [];
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
