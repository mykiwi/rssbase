<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The private subscriptions that RssBase keeps while the provider serves no spaces: exported on demand, kept through an
 * absence, and moved to the library at the first login that grants it.
 */
final class FallbackTest extends WebTestCase
{
    use GetsServices;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use KeepsAPrivateSubscriptionInRssBase;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
    }

    public function testTheFirstLoginThatGrantsTheLibraryMovesTheKeptSubscriptionsThere(): void
    {
        $this->keepOneInRssBase();
        $keptOn = self::kept()[0]->createdAt->format('Y-m-d');
        FakeSpaces::reset();
        FakeAuthorizationServer::store()->grantedScope = null;

        $this->signInAgain();

        self::assertRouteSame('feeds');
        self::assertSelectorTextSame(
            '[data-test="subscriptions-notice"]',
            text: 'Your private subscriptions kept by RssBase are now in your account.',
        );
        static::assertSame(
            [self::key()],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], self::kept());
        static::assertSame($keptOn, substr(
            (string) (
                FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key()]['createdAt']
                ?? ''
            ),
            offset: 0,
            length: 10,
        ));
    }

    public function testASubscriptionAlreadyInTheLibraryIsNotWrittenAgain(): void
    {
        $this->keepOneInRssBase();
        FakeSpaces::reset();
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            'feedUrl' => self::FEED,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        FakeAuthorizationServer::store()->grantedScope = null;

        $this->signInAgain();

        $library = FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame([self::key()], array_keys($library));
        static::assertSame('2026-11-20T10:00:00.000Z', $library[self::key()]['createdAt'] ?? null);
        static::assertSame([], self::kept());
    }

    public function testAMoveThatFailsKeepsTheSubscriptionsForTheNextLogin(): void
    {
        $this->keepOneInRssBase();
        FakeAuthorizationServer::store()->grantedScope = null;

        $this->signInAgain();

        self::assertRouteSame('feeds');
        static::assertCount(1, self::kept());
        self::assertSelectorNotExists('[data-test="subscriptions-notice"]');
    }

    public function testALoginThatRefusesTheLibraryForgetsItsFeeds(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            'feedUrl' => self::FEED,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        $this->signIn();
        static::assertSame(['space'], $this->indexedPlaces());

        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signInAgain();

        static::assertSame([], $this->indexedPlaces());
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorExists('[data-test="library-missing"]');
    }

    private function signInAgain(): void
    {
        $this->client->getCookieJar()->clear();
        $this->signIn();
    }

    /**
     * @return list<string>
     */
    private function indexedPlaces(): array
    {
        /** @var list<string> */
        return self::service(Connection::class)->fetchFirstColumn('SELECT place FROM account_feed');
    }
}
