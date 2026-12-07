<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * The screen "Edit" in a browser: categories added with the keyboard, one removed, then the bar of "Articles".
 */
final class EditSubscriptionBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    public function testCategoriesAddedWithTheKeyboardShowInTheBarOfArticles(): void
    {
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
        $key = (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
            'feedUrl' => self::FEED,
            'title' => 'Letters',
            'tags' => ['Old'],
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        $page = $this->signIn();
        $page->goto(self::SITE . "/feeds/{$key}");

        $page->locator('[data-test="edit-feed-link"]')->click();
        $page->waitForURL(self::SITE . "/feeds/{$key}/edit");
        expect($page->getByText('Public subscription: anyone can read its categories'))->toBeVisible();

        $new = $page->getByRole('combobox', ['name' => 'Add a category']);
        $new->fill('Sport');
        $new->press('Enter');
        $new->fill('  Paid  ');
        $page->getByRole('button', ['name' => 'Add', 'exact' => true])->click();
        $page
            ->locator('[data-categories-field-target="list"] [data-test="category-chip"]')
            ->filter(['hasText' => 'Old'])
            ->click();
        expect($page->getByRole('checkbox', ['name' => 'Old']))->not()->toBeChecked();
        expect($page->locator('[data-categories-field-target="list"] input:checked'))->toHaveCount(2);
        $page->getByLabel('Title')->fill('My letters');
        $page->locator('[data-test="edit-save"]')->click();
        $page->waitForURL(self::SITE . "/feeds/{$key}");
        expect($page->locator('h1'))->toHaveText('My letters');

        $page->goto(self::SITE . '/feeds');
        expect($page->locator('[data-test="category-pill"]')->nth(0))->toContainText('Paid');
        expect($page->locator('[data-test="category-pill"]')->nth(1))->toContainText('Sport');
        static::assertSame(
            ['Paid', 'Sport'],
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[$key]['tags'] ?? null,
        );
        self::assertNoBrowserError($page);
    }
}
