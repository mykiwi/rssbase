<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\LanguageModel\LanguageModels;
use App\Repository\AccountFeedSuggestions;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * "AI suggestions" in the list of the categories, in the browser of Bob, whom ADMIN_DIDS lists: they come while he
 * types, and he chooses one with the pointer or the keyboard.
 */
final class SuggestedCategoriesBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;
    use GetsServices;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    public function testTheSuggestionsComeWithoutMovingTheListNorTheTypedText(): void
    {
        $page = $this->openTheScreen();
        $suggestions = self::service(AccountFeedSuggestions::class);
        $bob = Did::fromString(FakeAtProtoNetwork::BOB_DID);
        // The search of another page is under way, which the worker of the tests never ends: 6 seconds are left to it.
        $suggestions->takeSearch($bob, self::key(self::FEED), new \DateTimeImmutable('-22 seconds'));
        $field = $page->getByRole('combobox', ['name' => 'Add a category']);

        $field->click();
        expect(self::block($page)->locator('[data-test="category-suggestions-searching"]'))->toBeVisible();
        expect($page->locator('[data-test="category-status"]'))->toHaveText('Searching for suggestions…');
        $field->pressSequentially('r');
        $weather = $page->locator('[data-test="category-option"]')->filter(['hasText' => 'Weather']);
        $before = $weather->boundingBox();
        $suggestions->save($bob, self::key(self::FEED), ['Rugby'], new \DateTimeImmutable());

        $rugby = self::block($page)->getByRole('option', ['name' => 'Rugby']);
        expect($rugby)->withTimeout(10_000)->toBeVisible();
        expect($page->locator('[data-test="category-status"]'))->toHaveText('1 AI suggestion');
        expect($field)->toBeFocused();
        expect($field)->toHaveValue('r');
        static::assertNotNull($before);
        static::assertEquals($before, $weather->boundingBox());

        $rugby->click();
        expect($page->getByRole('checkbox', ['name' => 'Rugby']))->toBeChecked();
        expect(self::block($page))->toBeHidden();
        static::assertSame([], $this->savedCategories());
        $page->locator('[data-test="edit-save"]')->click();
        $page->waitForURL(self::SITE . '/feeds/' . self::key(self::FEED));
        static::assertSame(['Rugby'], $this->savedCategories());
        static::assertSame([], FakeLanguageModels::requests());
        self::assertNoBrowserError($page);
    }

    public function testSuggestionsThatDoNotSuitTheTypedTextLeaveTheListInPlace(): void
    {
        $page = $this->openTheScreen();
        $suggestions = self::service(AccountFeedSuggestions::class);
        $bob = Did::fromString(FakeAtProtoNetwork::BOB_DID);
        $suggestions->takeSearch($bob, self::key(self::FEED), new \DateTimeImmutable('-22 seconds'));
        $field = $page->getByRole('combobox', ['name' => 'Add a category']);
        $field->click();
        expect($page->locator('[data-test="category-status"]'))->toHaveText('Searching for suggestions…');
        $field->pressSequentially('wea');
        $weather = $page->locator('[data-test="category-option"]')->filter(['hasText' => 'Weather']);
        $before = $weather->boundingBox();

        $suggestions->save($bob, self::key(self::FEED), ['Rugby'], new \DateTimeImmutable());
        expect($page->locator('[data-test="category-status"]'))->withTimeout(10_000)->toHaveText('1 AI suggestion');

        static::assertNotNull($before);
        static::assertEquals($before, $weather->boundingBox());
        expect(self::block($page)->locator('[data-test="category-suggested"]'))->toBeHidden();
        // The next key takes the empty block away.
        $field->pressSequentially('t');
        expect(self::block($page))->toBeHidden();
        self::assertNoBrowserError($page);
    }

    public function testTheKeyboardOpensThemChoosesOneAndFindsThemAgainAtTheNextOpening(): void
    {
        $page = $this->openTheScreen();
        FakeLanguageModels::answer(LanguageModels::MODEL, ['existing' => ['travel', 'Weather'], 'new' => []]);
        $field = $page->getByRole('combobox', ['name' => 'Add a category']);

        $page->getByLabel('Address of the feed')->press('Tab');
        expect($field)->toBeFocused();
        expect(self::block($page)->getByRole('option'))->toHaveCount(2);
        $field->press('ArrowDown');
        expect(self::block($page)->getByRole('option', ['name' => 'Travel']))->toHaveAttribute('aria-selected', 'true');
        $field->press('Enter');
        expect($page->getByRole('checkbox', ['name' => 'Travel']))->toBeChecked();
        expect(self::block($page)->locator('[data-test="category-suggested"]:not([hidden])'))->toHaveCount(1);

        // Left without saving, then opened again: the subscription has no category, and nothing more is asked.
        $page->goto(self::SITE . '/feeds/' . self::key(self::FEED) . '/edit');
        expect($page->locator('[data-test="category-chip"]'))->toHaveCount(0);
        $field->click();
        expect(self::block($page)->locator('[data-test="category-suggested"]:not([hidden])'))->toHaveCount(2);
        $field->fill('weath');
        expect(self::block($page)->locator('[data-test="category-suggested"]:not([hidden])'))->toHaveCount(1);
        self::assertNoBrowserError($page);
        static::assertCount(1, FakeLanguageModels::requests());
    }

    private function openTheScreen(): PageInterface
    {
        FakeWeb::feed(self::FEED, title: 'Letters', items: [['guid' => '1', 'title' => 'A match in the rain']]);
        foreach ([
            self::FEED => [],
            'https://a.fake.test/feed.xml' => ['Rugby', 'Travel', 'Weather'],
        ] as $feed => $tags) {
            FakeRepository::put(FakeAtProtoNetwork::BOB_DID, Subscription::COLLECTION, self::key($feed), [
                'feedUrl' => $feed,
                'title' => 'A feed',
                'tags' => $tags,
                'createdAt' => '2026-11-20T10:00:00.000Z',
            ]);
        }
        $page = $this->signIn(FakeAtProtoNetwork::BOB);
        $page->goto(self::SITE . '/feeds/' . self::key(self::FEED) . '/edit');

        return $page;
    }

    private static function block(PageInterface $page): LocatorInterface
    {
        return $page->locator('[data-test="category-suggestions"]');
    }

    private function savedCategories(): mixed
    {
        $records = FakeRepository::records(FakeAtProtoNetwork::BOB_DID, Subscription::COLLECTION);

        return $records[self::key(self::FEED)]['tags'] ?? [];
    }

    private static function key(string $address): string
    {
        return (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
    }
}
