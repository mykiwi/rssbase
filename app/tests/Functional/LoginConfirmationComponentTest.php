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
}
