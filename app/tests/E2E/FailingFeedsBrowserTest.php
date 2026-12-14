<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeWeb;
use Doctrine\DBAL\Connection;
use Playwright\Assertions\LocatorAssertions;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * "Ignore" hides the new address of a failing feed in this browser only, until the search of its site finds another.
 */
final class FailingFeedsBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    private const string FEED = 'https://first.fake.test/feed.xml';

    public function testIgnoreHidesTheNewAddressInThisBrowserUntilTheSearchFindsAnother(): void
    {
        self::follow(key: 'first', title: 'First', createdAt: '2026-11-01T10:00:00.000Z');
        self::follow(key: 'second', title: 'Second', createdAt: '2026-11-02T10:00:00.000Z');
        FakeWeb::feed('https://second.fake.test/feed.xml', title: 'Second', items: []);
        $page = $this->signIn();
        self::suggest('https://first.fake.test/new.xml');
        self::openSubscriptions($page);
        $suggestion = $page->locator('[data-test="feed-suggestion"]');
        $ignore = $page->getByRole('button', ['name' => 'Ignore the new address of First']);
        expect($suggestion)->toBeVisible();

        $ignore->click();
        expect($suggestion)->toBeHidden();
        expect($page->locator('[data-test="suggestion-ignored"]'))->toBeVisible();
        expect($page->getByRole('button', ['name' => 'Undo']))->toBeFocused();
        // expect() of playwright-php has no toHaveAccessibleDescription().
        new LocatorAssertions($page->getByRole('button', ['name' => 'Undo']))->toHaveAccessibleDescription(
            'New address ignored in this browser.',
        );
        $page->getByRole('button', ['name' => 'Undo'])->click();
        expect($suggestion)->toBeVisible();
        expect($ignore)->toBeFocused();

        $ignore->click();
        // A render of the list keeps the address hidden.
        $page->getByRole('button', ['name' => 'Unsubscribe from Second'])->click();
        self::assertTitles($page, ['First']);
        expect($suggestion)->toBeHidden();
        $page->reload();
        expect($page->locator('[data-test="feed"]'))->toHaveCount(1);
        expect($suggestion)->toBeHidden();

        // Another browser keeps no refusal of its own.
        $page->evaluate('() => localStorage.clear()');
        $page->reload();
        expect($suggestion)->toBeVisible();

        $ignore->click();
        self::suggest('https://first.fake.test/newer.xml');
        $page->reload();
        expect($page->locator('[data-test="suggestion-address"]'))->toHaveText('first.fake.test/newer.xml');
        expect($suggestion)->toBeVisible();
        self::assertNoBrowserError($page);
    }

    private static function suggest(string $address): void
    {
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('UPDATE feed SET suggested_url = ?, address_searched_at = failing_since WHERE url = ?', [
            $address,
            self::FEED,
        ]);
    }
}
