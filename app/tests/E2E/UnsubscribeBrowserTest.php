<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeAuthorizationServer;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * "Unsubscribe" acts at once, and "Undo" stays within reach for a while, by keyboard as by pointer.
 */
final class UnsubscribeBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    /**
     * With the keyboard alone: the pointer, which also holds the delay, stays out of the page.
     */
    public function testTheTimeToUndoEndsAfterADelayOnceTheFocusLeavesTheMessage(): void
    {
        self::follow(key: 'first', title: 'First', createdAt: '2026-11-01T10:00:00.000Z');
        $this->getPage()->clock()->install();
        $page = $this->signIn();
        self::openSubscriptions($page);
        $page->mouse()->move(x: 0, y: 0);

        $page->getByRole('button', ['name' => 'Unsubscribe from First'])->press('Enter');
        $message = $page->locator('[data-test="unsubscribed"]');
        expect($page->getByRole('button', ['name' => 'Undo']))->toBeFocused();
        // The delay waits while the focus is on the message. Live sends an action in a later task: a second leaves
        // time for a "forget" that the jump would have fired.
        $page->clock()->fastForward(10_000);
        $page->waitForFunction('() => new Promise((resolve) => setTimeout(() => resolve(true), 1000))');
        expect($message)->toBeVisible();

        $page->keyboard()->press('Shift+Tab');
        $page->clock()->fastForward(10_000);

        expect($message)->toHaveCount(0);
        expect($page->locator('[data-test="feeds-empty"]'))->toBeVisible();
        self::assertNoBrowserError($page);
    }

    public function testASecondUnsubscriptionGetsItsOwnMessage(): void
    {
        self::follow(key: 'first', title: 'First', createdAt: '2026-11-01T10:00:00.000Z');
        self::follow(key: 'second', title: 'Second', createdAt: '2026-11-02T10:00:00.000Z');
        $page = $this->signIn();
        self::openSubscriptions($page);

        $page->getByRole('button', ['name' => 'Unsubscribe from Second'])->click();
        expect($page->locator('[data-test="unsubscribed"]'))->toContainText('Unsubscribed from Second');
        $page->getByRole('button', ['name' => 'Unsubscribe from First'])->click();

        expect($page->locator('[data-test="unsubscribed"]'))->toContainText('Unsubscribed from First');
        expect($page->getByRole('button', ['name' => 'Undo']))->toBeFocused();
        $page->getByRole('button', ['name' => 'Undo'])->click();
        self::assertTitles($page, ['First']);
        self::assertNoBrowserError($page);
    }

    public function testAnUnsubscriptionThatThePdsRefusesOffersToApproveAgain(): void
    {
        self::follow(key: 'first', title: 'First', createdAt: '2026-11-01T10:00:00.000Z');
        // Every access token expires at once: the PDS refuses them, even refreshed.
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $page = $this->signIn();
        self::openSubscriptions($page);

        $page->getByRole('button', ['name' => 'Unsubscribe from First'])->click();

        expect($page->locator('[data-test="feeds-error"]'))->toContainText('no longer lets RssBase');
        expect($page->locator('[data-test="feeds"]')->getByRole('button', ['name' => 'Approve again']))->toBeVisible();
        self::assertTitles($page, ['First']);
        self::assertNoBrowserError($page);
    }
}
