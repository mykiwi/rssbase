<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeProviderRoute;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

final class LoginSuggestionsBrowserTest extends PlaywrightTestCase
{
    use ResetsRateLimiters;

    /** Browsers refuse a cookie for "localhost": the languages share a session on a domain of two labels. */
    private const string SITE = 'http://rssbase.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        FakeAtProtoNetwork::reset();
        // 127.0.0.1 receives the callback of the loopback client.
        static::getPlaywrightClient()->setInterceptedHosts(['rssbase.localhost', '127.0.0.1']);
        // After the client, which boots the kernel that serves the browser.
        self::resetRateLimiters();

        // The card of an account that signed in before has no posts, and the other tests of the suite sign Alice in.
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM account');
    }

    public function testAVisitorFindsTheirAccountWithTheArrowsConfirmsItAndArrivesOnMyFeeds(): void
    {
        $page = $this->getPage();
        $page->context()->route('https://*.fake.test/**', new FakeProviderRoute());
        $page->goto(self::SITE . '/login');

        $field = self::field($page);
        $field->pressSequentially('ali');
        $suggestion = $page->locator('[data-test="suggestion"]');
        expect($suggestion)->toHaveCount(1);
        expect($suggestion)->toContainText('Alice');
        expect($field)->toHaveAttribute('aria-expanded', value: 'true');
        // The list of the browser would cover the one of the page.
        expect($field)->toHaveAttribute('autocomplete', value: 'off');
        expect($page->locator('[data-test="suggestions-count"]'))->toHaveText('1 suggestion');
        self::assertTheImageIsShown($page, selector: '[data-test="suggestion-avatar"]');

        $field->press('ArrowDown');
        expect($field)->toHaveValue(FakeAtProtoNetwork::ALICE);
        expect($field)->toHaveAttribute('aria-activedescendant', value: 'handle-option-1');
        expect($page->locator('[data-handle-combobox-target="chosenName"]'))->toHaveText('Alice');

        $field->press('Enter');
        expect($page->locator('h1'))->toHaveText('Is this you?');
        expect($page->locator('[data-test="confirmation-name"]'))->toHaveText('Alice');
        expect($page->locator('[data-test="confirmation-handle"]'))->toHaveText('@' . FakeAtProtoNetwork::ALICE);
        self::assertTheImageIsShown($page, selector: '[data-test="confirmation-avatar"]');
        // The browser dates the posts in its time zone, UTC−11 (phpunit.dist.xml): the latest one, of 2026-11-23 at
        // 09:00 UTC, is of the 22nd there.
        $date = $page->locator('[data-test="confirmation-post"] a')->first();
        expect($date)->toHaveText('11/22/26');
        expect($date)->toHaveAttribute('aria-label', value: 'Post of Nov 22, 2026 on Bluesky (opens in a new tab)');

        $page->getByRole('button', ['name' => 'Yes, continue'])->click();
        $page->waitForURL('https://auth.fake.test/oauth/authorize**');
        $page->getByRole('link', ['name' => 'Approve'])->click();

        $page->waitForURL(self::SITE . '/feeds');
        expect($page->locator('[data-test="account-handle"]'))->toHaveText('@' . FakeAtProtoNetwork::ALICE);

        $toBluesky = array_filter(
            array_map(static fn($request): string => $request->url(), $page->requests()),
            static fn(string $url): bool => str_contains((string) parse_url($url, \PHP_URL_HOST), 'bsky'),
        );
        static::assertSame([], array_values($toBluesky));
        self::assertNoBrowserError($page);
    }

    public function testEnterWithoutArrowSendsWhatTheFieldShows(): void
    {
        $page = $this->getPage();
        $page->goto(self::SITE . '/login');

        $field = self::field($page);
        $field->pressSequentially('ali');
        expect($page->locator('[data-test="suggestion"]'))->toHaveCount(1);
        $field->press('Enter');

        // ali.bsky.social, the typed handle completed, has no account in the fake network.
        expect($page->locator('#handle-error'))
            ->toHaveText('No account has this handle. Check how it’s spelled, then try again.');
        expect($field)->toHaveValue('ali');
        expect($field)->toHaveAttribute('aria-invalid', value: 'true');
        self::assertNoBrowserError($page);
    }

    public function testAClickFillsTheFieldEscapeClosesTheListAndNotMeGivesTheFieldBack(): void
    {
        $page = $this->getPage();
        $page->goto(self::SITE . '/login');
        $field = self::field($page);
        $panel = $page->locator('[data-handle-combobox-target="panel"]');

        $field->pressSequentially('ali');
        $page->locator('[data-test="suggestion"]')->click();
        expect($field)->toHaveValue(FakeAtProtoNetwork::ALICE);
        expect($panel)->toBeHidden();
        expect($field)->toBeFocused();
        expect($page->locator('h1'))->toHaveText('Sign in');

        $field->press('Backspace');
        expect($panel)->toBeVisible();
        $field->press('Escape');
        expect($panel)->toBeHidden();
        expect($field)->toHaveValue(substr(FakeAtProtoNetwork::ALICE, offset: 0, length: -1));

        $field->fill(FakeAtProtoNetwork::ALICE);
        $page->getByRole('button', ['name' => 'Continue'])->click();
        expect($page->locator('h1'))->toHaveText('Is this you?');
        $page->getByRole('button', ['name' => 'This is not me'])->click();

        expect($page->locator('h1'))->toHaveText('Sign in');
        expect($field)->toHaveValue(FakeAtProtoNetwork::ALICE);
        expect($field)->toBeFocused();
        self::assertNoBrowserError($page);
    }

    private static function field(PageInterface $page): LocatorInterface
    {
        return $page->getByRole('combobox', ['name' => 'Handle', 'exact' => true]);
    }

    /**
     * The avatar comes from /avatars, which relays the CDN of the fake network.
     */
    private static function assertTheImageIsShown(PageInterface $page, string $selector): void
    {
        expect($page->locator($selector))->toBeVisible();
        $page->waitForFunction(\sprintf('() => document.querySelector(%s)?.complete', json_encode($selector)));

        static::assertSame(1, $page->locator($selector)->evaluate('image => image.naturalWidth'));
    }

    private static function assertNoBrowserError(PageInterface $page): void
    {
        $consoleErrors = array_filter(
            $page->consoleMessages(),
            static fn($message): bool => 'error' === $message->type(),
        );
        static::assertSame([], array_map(static fn($message): string => $message->text(), $consoleErrors));
        static::assertSame([], $page->pageErrors());
    }
}
