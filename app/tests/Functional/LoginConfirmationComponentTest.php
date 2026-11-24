<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class LoginConfirmationComponentTest extends WebTestCase
{
    use InteractsWithLiveComponents;
    use ResetsRateLimiters;

    /** A provider that the catalog of RssBase does not list. */
    private const string OTHER_PDS = 'https://pds.other.test';
    private const string OTHER_ISSUER = 'https://auth.other.test';

    private const string ALICE_AVATAR =
        '/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/' . FakeAtProtoNetwork::ALICE_AVATAR_CID;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
    }

    public function testContinueShowsTheCardOfTheAccountWithItsProvider(): void
    {
        $page = $this
            ->createLiveComponent('LoginForm', ['query' => '@Alice.Fake.Test'])
            ->call('continue')
            ->render()
            ->crawler();

        static::assertSame('Is this you?', $page->filter('h1')->text());
        static::assertSame(
            'Check the account before you go to auth.fake.test.',
            $page->filter('[data-test="confirmation-intro"]')->text(),
        );
        static::assertSame('Alice', $page->filter('[data-test="confirmation-name"]')->text());
        static::assertSame('@' . FakeAtProtoNetwork::ALICE, $page->filter('[data-test="confirmation-handle"]')->text());
        static::assertSame(self::ALICE_AVATAR, $page->filter('[data-test="confirmation-avatar"]')->attr('src'));
        // In the tests, every provider of the catalog leads to the fake authorization server: the first one names it.
        static::assertSame(
            'You are going to approve RssBase at Eurosky (auth.fake.test)',
            $page->filter('[data-test="confirmation-provider"]')->text(),
        );
        static::assertCount(0, $page->filter('input[name="handle"]'));
    }

    public function testTheCardOfAnAccountWithoutProfileShowsItsHandleAndTheNeutralImage(): void
    {
        $page = $this->createLiveComponent('LoginForm', ['query' => 'bob'])->call('continue')->render()->crawler();

        static::assertSame(FakeAtProtoNetwork::BOB, $page->filter('[data-test="confirmation-name"]')->text());
        static::assertCount(0, $page->filter('[data-test="confirmation-handle"]'));
        static::assertCount(1, $page->filter('[data-test="confirmation-avatar-neutral"]'));
    }

    public function testYesLeavesForTheAuthorizationServerOfTheAccount(): void
    {
        $component = $this->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])->call('continue');
        $component->call('confirm');

        static::assertTrue($component->response()->isRedirect());
        static::assertStringStartsWith(
            'https://auth.fake.test/oauth/authorize?',
            (string) $component->response()->headers->get('Location'),
        );
    }

    public function testNotMeGivesTheFieldBackWithTheTypedText(): void
    {
        $page = $this
            ->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])
            ->call('continue')
            ->call('back')
            ->render()
            ->crawler();

        static::assertSame('Sign in', $page->filter('h1')->text());
        static::assertSame(FakeAtProtoNetwork::ALICE, $page->filter('input[name="handle"]')->attr('value'));
        static::assertCount(0, $page->filter('[data-test="confirmation"]'));
    }

    public function testOnTheFrenchSiteTheCardNamesTheProviderToAuthorize(): void
    {
        $page = $this
            ->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])
            ->setRouteLocale('fr')
            ->call('continue')
            ->render()
            ->crawler();

        static::assertSame(
            'Vérifiez le compte avant de partir chez auth.fake.test.',
            $page->filter('[data-test="confirmation-intro"]')->text(),
        );
        static::assertSame(
            'Vous allez autoriser RssBase chez Eurosky (auth.fake.test)',
            $page->filter('[data-test="confirmation-provider"]')->text(),
        );
    }

    public function testAProviderOutsideTheCatalogIsNamedByItsDomain(): void
    {
        self::hostOutsideTheCatalog('dave.fake.test', did: 'did:plc:dave234567abcdefghijklmn');

        $page = $this
            ->createLiveComponent('LoginForm', ['query' => 'dave.fake.test'])
            ->call('continue')
            ->render()
            ->crawler();

        static::assertSame(
            'You are going to approve RssBase at auth.other.test',
            $page->filter('[data-test="confirmation-provider"]')->text(),
        );
    }

    /**
     * Live signs the props of the card, without an expiry: a card kept from before the account moved must
     * not send it to the authorization server it has left.
     */
    public function testACardWhoseAccountHasMovedSinceDoesNotLeave(): void
    {
        $component = $this->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])->call('continue');
        self::hostOutsideTheCatalog(FakeAtProtoNetwork::ALICE, did: FakeAtProtoNetwork::ALICE_DID);

        $page = $component->call('confirm')->render()->crawler();

        static::assertSame(200, $component->response()->getStatusCode());
        static::assertSame('The sign-in didn’t complete. Try again.', $page->filter('#handle-error')->text());
        static::assertSame(FakeAtProtoNetwork::ALICE, $page->filter('input[name="handle"]')->attr('value'));
    }

    #[TestWith(['nobody.fake.test', null, 'No account has this handle. Check how it’s spelled, then try again.'])]
    #[TestWith([
        FakeAtProtoNetwork::ALICE,
        'pds.fake.test',
        'Your provider can’t be reached right now. Try again in a moment.',
    ])]
    public function testAFailedResolutionKeepsTheFieldWithTheErrorOfTheLogin(
        string $query,
        ?string $unreachable,
        string $message,
    ): void {
        if (null !== $unreachable) {
            FakeAtProtoNetwork::makeUnreachable($unreachable);
        }

        $page = $this->createLiveComponent('LoginForm', ['query' => $query])->call('continue')->render()->crawler();

        static::assertSame($message, $page->filter('#handle-error')->text());
        static::assertSame($query, $page->filter('input[name="handle"]')->attr('value'));
        static::assertCount(0, $page->filter('[data-test="confirmation"]'));
    }

    private static function hostOutsideTheCatalog(string $handle, string $did): void
    {
        FakeAtProtoNetwork::publish(self::OTHER_PDS . '/.well-known/oauth-protected-resource', [
            'resource' => self::OTHER_PDS,
            'authorization_servers' => [self::OTHER_ISSUER],
        ]);
        FakeAtProtoNetwork::addAccount($handle, $did, pds: self::OTHER_PDS);
    }
}
