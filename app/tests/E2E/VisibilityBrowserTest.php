<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use Playwright\Symfony\Test\PlaywrightTestCase;

use function Playwright\Testing\expect;

/**
 * A private subscription from the form, then public again after its confirmation, with the keyboard.
 */
final class VisibilityBrowserTest extends PlaywrightTestCase
{
    use BrowsesMyFeeds;

    public function testAPrivateSubscriptionBecomesPublicAfterAConfirmationThatTheKeyboardReaches(): void
    {
        FakeWeb::rssFeed(
            'https://letters.fake.test/feed.xml?token=s3cr3t',
            title: 'Letters',
            site: 'https://letters.fake.test/',
        );
        $page = $this->signIn();
        self::openSubscriptions($page);

        $page->getByLabel('Address of a site or of a feed')->fill('https://letters.fake.test/feed.xml?token=s3cr3t');
        $page->getByLabel('Private')->check();
        $page->getByRole('button', ['name' => 'Subscribe', 'exact' => true])->click();
        $page->waitForURL(self::SITE . '/subscriptions');

        expect($page->locator('[data-test="private-badge"]'))->toHaveText('Private');
        static::assertCount(1, FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $page->getByRole('button', ['name' => 'Make public: Letters'])->press('Enter');
        expect($page->getByRole('alertdialog', ['name' => 'Make this subscription public?']))->toBeVisible();
        expect($page->locator('[data-test="confirm-address"]'))
            ->toHaveText('https://letters.fake.test/feed.xml?token=s3cr3t');
        expect($page->getByRole('button', ['name' => 'Cancel']))->toBeFocused();

        $page->keyboard()->press('Escape');
        expect($page->locator('[data-test="confirm-public"]'))->toHaveCount(0);
        expect($page->getByRole('button', ['name' => 'Make public: Letters']))->toBeFocused();
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $page->keyboard()->press('Enter');
        $page->getByRole('button', ['name' => 'Make public', 'exact' => true])->click();
        expect($page->locator('[data-test="private-badge"]'))->toHaveCount(0);
        expect($page->getByRole('button', ['name' => 'Make private: Letters']))->toBeFocused();
        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoBrowserError($page);
    }
}
