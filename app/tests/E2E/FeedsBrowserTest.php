<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeMercureStream;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use App\Tests\Fake\FakeWeb;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

final class FeedsBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testAUserSubscribesUnsubscribesAndPutsTheFeedBackAtItsPlace(): void
    {
        FakeWeb::rssFeed('https://first.fake.test/feed.xml', title: 'First', site: 'https://first.fake.test/');
        FakeWeb::page('https://second.fake.test/', feeds: ['Posts' => '/feed.xml']);
        FakeWeb::rssFeed('https://second.fake.test/feed.xml', title: 'Second', site: 'https://second.fake.test/');
        $page = $this->signIn();
        self::openSubscriptions($page);

        self::subscribe($page, address: 'first.fake.test/feed.xml');
        self::subscribe($page, address: 'https://second.fake.test/');
        self::assertTitles($page, ['Second', 'First']);

        $page->getByRole('button', ['name' => 'Unsubscribe from Second'])->click();

        expect($page->locator('[data-test="unsubscribed"]'))->toContainText('Unsubscribed from Second');
        self::assertTitles($page, ['First']);
        // The next step of a keyboard user.
        expect($page->getByRole('button', ['name' => 'Undo']))->toBeFocused();
        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $page->getByRole('button', ['name' => 'Undo'])->click();

        self::assertTitles($page, ['Second', 'First']);
        expect($page->locator('[data-test="unsubscribed"]'))->toHaveCount(0);
        // The button that had the focus left with the message: the focus is back in the line.
        expect($page->getByRole('button', ['name' => 'Unsubscribe from Second']))->toBeFocused();
        static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }

    public function testTheFeedsOfSkyreaderAreInMyFeedsAfterTheLoginOfANewAccount(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null, 'https://b.example/feed' => 'atproto.shares']);

        $page = $this->signIn();
        self::openSubscriptions($page);

        expect($page->locator('[data-test="feed-link"]'))->toHaveText('a.example/feed');
        // The page listened to the hub for the end of the import, which the kernel of the tests serves.
        expect($page->locator('[data-test="feeds"]'))
            ->toHaveAttribute('data-controller', value: 'account-listener live');
        self::assertNoBrowserError($page);
    }

    public function testThePageReadsTheListOnceWhenItsSubscriptionOpensAgain(): void
    {
        FakeMercureStream::reopenEvery(300);
        $page = $this->signIn();
        self::openSubscriptions($page);

        // The stream of the fake hub ends at once, and the browser opens it again, as before the expiry of a token.
        foreach (range(start: 1, end: 3) as $opening) {
            $page->waitForRequest('**/.well-known/mercure**');
        }

        // The end of the import, which reads the imported feeds, the opening of "Articles", the render of
        // "Subscriptions", then the one of the first opening, for an import that ended before it.
        static::assertCount(4, array_filter(
            FakeAtProtoNetwork::requests(),
            static fn(string $request): bool => (
                str_contains($request, 'com.atproto.repo.listRecords')
                && str_contains($request, 'collection=' . Subscription::COLLECTION)
                && str_contains($request, 'limit=100')
            ),
        ));
        self::assertNoBrowserError($page);
    }
}
