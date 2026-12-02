<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccountDisplayTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
    }

    public function testMyFeedsShowsTheAvatarRelayedByRssBaseTheNameTheHandleAndAMenuToSignOut(): void
    {
        $client = static::createClient();
        self::answer($client, self::submitHandle($client, FakeAtProtoNetwork::ALICE), FakeAtProtoNetwork::ALICE_DID);

        self::assertSelectorTextSame('[data-test="account-name"]', text: 'Alice');
        self::assertSelectorTextSame('[data-test="account-handle"]', text: '@' . FakeAtProtoNetwork::ALICE);
        // A disclosure of HTML, whose button is the account itself: the menu opens and signs out without JavaScript too.
        self::assertSelectorTextContains('details[data-test="account"] > summary', text: 'Account options');
        self::assertSelectorExists('details[data-test="account"] > summary [data-test="account-name"]');
        self::assertSelectorExists('details[data-test="account"] > summary [data-test="account-avatar"]');
        self::assertSelectorExists('details[data-test="account"] form button[type="submit"]:contains("Sign out")');
        // Signed in, the header holds the sections of the reader and the account, without the links of the public
        // pages to other sites: the menu of the account holds a submenu of the languages, which names the current
        // one, above the sign-out.
        self::assertSelectorTextSame('header nav a[aria-current="page"]', text: 'Articles');
        self::assertSelectorNotExists('header a[href^="http"]');
        self::assertSelectorNotExists('header [data-controller="language-menu"]');
        self::assertSelectorTextContains('[data-test="account-languages"] > summary', text: 'Language');
        self::assertSelectorTextContains('[data-test="account-languages"] > summary', text: 'English');
        self::assertSelectorTextContains('[data-test="account-languages"] a[aria-current="true"]', text: 'English');
        self::assertSelectorTextContains('[data-test="account-languages"] a[hreflang="fr"]', text: 'Français');
        // The thumbnail of the login suggestions: the browser never reaches the PDS nor Bluesky.
        static::assertSame(
            '/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/' . FakeAtProtoNetwork::ALICE_AVATAR_CID,
            $client->getCrawler()->filter('[data-test="account-avatar"]')->attr('src'),
        );
    }

    public function testAnAccountWithoutProfileShowsANeutralImageAndItsHandleAlone(): void
    {
        $client = static::createClient();
        self::answer($client, self::submitHandle($client, FakeAtProtoNetwork::BOB), FakeAtProtoNetwork::BOB_DID);

        self::assertSelectorExists('[data-test="account-avatar-neutral"]');
        self::assertSelectorNotExists('[data-test="account-avatar"]');
        self::assertSelectorNotExists('[data-test="account-name"]');
        self::assertSelectorTextSame('[data-test="account-handle"]', text: '@' . FakeAtProtoNetwork::BOB);
    }
}
