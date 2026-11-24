<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Repository\AccountRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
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

        // The trace of the logins survives from one test to the next, and other tests sign Alice in.
        $connection = static::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM account');
        static::ensureKernelShutdown();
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
        static::assertSame(
            ['Reading my feeds on RssBase.', 'Second post.', 'First post.'],
            $page->filter('[data-test="confirmation-post"] p')->each(static fn(Crawler $post): string => $post->text()),
        );
        $link = $page->filter('[data-test="confirmation-post"] a')->first();
        static::assertSame(
            'https://bsky.app/profile/' . FakeAtProtoNetwork::ALICE_DID . '/post/3m6reading222',
            $link->attr('href'),
        );
        static::assertSame('_blank', $link->attr('target'));
        static::assertSame('11/23/26', $link->text());
        static::assertCount(0, $page->filter('input[name="handle"]'));
    }

    public function testTheCardOfAnAccountThatAlreadySignedInLeavesOutItsExplanations(): void
    {
        $accounts = static::getContainer()->get(AccountRepository::class);
        static::assertInstanceOf(AccountRepository::class, $accounts);
        $accounts->recordLogin(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            Handle::fromString(FakeAtProtoNetwork::ALICE),
        );
        static::ensureKernelShutdown();

        $page = $this
            ->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])
            ->call('continue')
            ->render()
            ->crawler();

        static::assertSame('Alice', $page->filter('[data-test="confirmation-name"]')->text());
        static::assertCount(0, $page->filter('[data-test="confirmation-posts"]'));
        static::assertSame(
            [],
            array_filter(FakeAtProtoNetwork::requests(), static fn(string $request): bool => str_contains(
                $request,
                'com.atproto.repo.listRecords',
            )),
        );
        static::assertCount(0, $page->filter('[data-test="confirmation-intro"]'));
        static::assertCount(0, $page->filter('[data-test="confirmation-provider"]'));
    }

    public function testTheCardOfAnAccountWithoutProfileNorPostsShowsItsHandleAndTheNeutralImageAlone(): void
    {
        $page = $this->createLiveComponent('LoginForm', ['query' => 'bob'])->call('continue')->render()->crawler();

        static::assertSame(FakeAtProtoNetwork::BOB, $page->filter('[data-test="confirmation-name"]')->text());
        static::assertCount(0, $page->filter('[data-test="confirmation-handle"]'));
        static::assertCount(1, $page->filter('[data-test="confirmation-avatar-neutral"]'));
        static::assertCount(0, $page->filter('[data-test="confirmation-posts"]'));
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
        static::assertSame('23/11/26', $page->filter('[data-test="confirmation-post"] time')->first()->text());
    }

    public function testTheCardOfAnAccountHiddenFromVisitorsShowsNoPost(): void
    {
        FakeAtProtoNetwork::publish(FakeAtProtoNetwork::PDS
        . '/xrpc/com.atproto.repo.getRecord?repo='
        . FakeAtProtoNetwork::ALICE_DID
        . '&collection=app.bsky.actor.profile&rkey=self', [
            'value' => [
                'displayName' => 'Alice',
                'labels' => ['values' => [['val' => '!no-unauthenticated']]],
            ],
        ]);

        $page = $this
            ->createLiveComponent('LoginForm', ['query' => FakeAtProtoNetwork::ALICE])
            ->call('continue')
            ->render()
            ->crawler();

        static::assertSame('Alice', $page->filter('[data-test="confirmation-name"]')->text());
        static::assertCount(0, $page->filter('[data-test="confirmation-posts"]'));
    }
}
