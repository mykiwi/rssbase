<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * The list under the field of the categories of the screen "Edit", in a browser: opened as the field takes the focus,
 * filtered, used with the keyboard and the pointer, and full at 10 categories.
 */
final class CategoryListBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    public function testTheListIsFilteredWithoutAccentsAndStaysOpenToAddSeveralCategories(): void
    {
        $page = $this->openTheScreen(categories: ['News'], others: ['École', 'Sport', 'News', 'Zoo']);
        $field = $page->getByRole('combobox', ['name' => 'Add a category']);
        expect(self::panel($page))->toBeHidden();

        // Each category of the account, without the one that the subscription has.
        $field->click();
        self::assertLines($page, ['École', 'Sport', 'Zoo']);
        expect($field)->toHaveAttribute('aria-expanded', 'true');

        $field->fill('ecole');
        self::assertLines($page, ['École']);
        self::create($page)->click();
        expect($page->getByRole('checkbox', ['name' => 'ecole']))->toBeChecked();
        self::assertLines($page, ['École', 'Sport', 'Zoo']);

        // The pointer, then the keyboard, without opening the list again.
        $page->getByRole('option', ['name' => 'Sport'])->click();
        expect($field)->toBeFocused();
        self::assertLines($page, ['École', 'Zoo']);
        $field->press('ArrowUp');
        expect($page->getByRole('option', ['name' => 'Zoo']))->toHaveAttribute('aria-selected', 'true');
        $field->press('Enter');
        expect($page->getByRole('checkbox', ['name' => 'Zoo']))->toBeChecked();
        self::assertLines($page, ['École']);

        // A category unchecked comes back in the list.
        $page->locator('[data-test="category-chip"]')->filter(['hasText' => 'News'])->click();
        $field->click();
        self::assertLines($page, ['École', 'News']);

        $field->press('Escape');
        expect(self::panel($page))->toBeHidden();
        $field->press('ArrowDown');
        expect(self::panel($page))->toBeVisible();
        $page->getByLabel('Title')->click();
        expect(self::panel($page))->toBeHidden();
        self::assertNoBrowserError($page);
        static::assertSame(['ecole', 'Sport', 'Zoo'], self::checked($page));
    }

    public function testTheListSaysThatTheTenthCategoryIsTheLast(): void
    {
        $page = $this->openTheScreen(
            categories: array_map(static fn(int $n): string => "C{$n}", range(start: 1, end: 9)),
            others: ['Sport'],
        );
        $field = $page->getByRole('combobox', ['name' => 'Add a category']);

        $field->fill('Tenth');
        $field->press('Enter');

        self::assertLines($page, []);
        expect($page->locator('[data-test="category-limit"]'))->toBeVisible();
        $field->fill('Eleventh');
        $field->press('Enter');
        expect(self::create($page))->toBeHidden();
        expect($field)->toHaveValue('Eleventh');
        self::assertNoBrowserError($page);
        static::assertCount(10, self::checked($page));
    }

    public function testTheKeyboardOfAPhoneDoesNotCoverTheList(): void
    {
        $page = $this->openTheScreen(categories: [], others: ['Sport', 'News', 'Zoo']);
        $page->setViewportSize(390, 844);
        $page->getByRole('combobox', ['name' => 'Add a category'])->click();

        $page->setViewportSize(390, 480);

        $page->waitForFunction(<<<'JS'
            () => document.querySelector('[data-test="category-list"]').getBoundingClientRect().bottom <= innerHeight
            JS);
        $field = $page->getByRole('combobox', ['name' => 'Add a category'])->boundingBox();
        static::assertNotNull($field);
        static::assertGreaterThan(0, $field['y']);
    }

    /**
     * @param list<string> $categories those of the subscription
     * @param list<string> $others     those of another subscription of the account
     */
    private function openTheScreen(array $categories, array $others): PageInterface
    {
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
        FakeWeb::rssFeed('https://other.fake.test/feed.xml', title: 'Other', site: 'https://other.fake.test/');
        foreach ([self::FEED => $categories, 'https://other.fake.test/feed.xml' => $others] as $address => $tags) {
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key($address), [
                'feedUrl' => $address,
                'title' => 'A feed',
                'tags' => $tags,
                'createdAt' => '2026-11-20T10:00:00.000Z',
            ]);
        }
        $page = $this->signIn();
        $page->goto(self::SITE . '/feeds/' . self::key(self::FEED) . '/edit');

        return $page;
    }

    /**
     * @param list<string> $names
     */
    private static function assertLines(PageInterface $page, array $names): void
    {
        $lines = $page->locator('[data-test="category-option"]:not([hidden])');
        expect($lines)->toHaveCount(\count($names));
        foreach ($names as $position => $name) {
            expect($lines->nth($position))->toContainText($name);
        }
    }

    /**
     * @return list<string> the names of the checked boxes
     */
    private static function checked(PageInterface $page): array
    {
        $chips = $page->locator('[data-test="category-chip"]:has(input:checked)');
        $names = [];
        for ($position = 0; $position < $chips->count(); ++$position) {
            $names[] = trim($chips->nth($position)->textContent() ?? '');
        }

        return $names;
    }

    private static function panel(PageInterface $page): LocatorInterface
    {
        return $page->locator('[data-test="category-list"]');
    }

    private static function create(PageInterface $page): LocatorInterface
    {
        return $page->locator('[data-test="category-create"]');
    }

    private static function key(string $address): string
    {
        return (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
    }
}
