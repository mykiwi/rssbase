<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The button of the screen "Edit" that turns on or off the analysis of a feed by a language model, for the accounts
 * that ADMIN_DIDS lists (Bob in the tests) only.
 */
final class FeedAnalysisSwitchTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        foreach ([FakeAtProtoNetwork::ALICE_DID, FakeAtProtoNetwork::BOB_DID] as $did) {
            FakeRepository::put($did, Subscription::COLLECTION, self::key(), [
                'feedUrl' => self::FEED,
                'title' => 'Letters',
                'createdAt' => '2026-11-20T10:00:00.000Z',
            ]);
        }
    }

    public function testAnAdministratorTurnsTheAnalysisOfAFeedOnThenOff(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);

        $edit = $this->client->request('GET', self::edit());
        static::assertStringStartsWith('Analysis off', $edit->filter('[data-test="feed-analysis-state"]')->text());

        $this->client->submit($edit->filter('[data-test="feed-analysis-submit"]')->form());

        static::assertResponseRedirects(self::edit(), expectedCode: 303);
        $edit = $this->client->followRedirect();
        static::assertSame(1, self::analysisOfTheFeed());
        static::assertStringStartsWith('Analysis on', $edit->filter('[data-test="feed-analysis-state"]')->text());
        static::assertSame('Stop the analysis', $edit->filter('[data-test="feed-analysis-submit"]')->text());

        $this->client->submit($edit->filter('[data-test="feed-analysis-submit"]')->form());

        static::assertResponseRedirects(self::edit(), expectedCode: 303);
        static::assertSame(0, self::analysisOfTheFeed());
    }

    public function testAReaderNeitherSeesTheButtonNorReachesIt(): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $edit = $this->client->request('GET', self::edit());
        static::assertResponseIsSuccessful();
        static::assertCount(0, $edit->filter('[data-test="feed-analysis"]'));

        $this->client->request('POST', '/feeds/' . self::key() . '/analysis', ['on' => '1']);

        static::assertResponseStatusCodeSame(403);
        static::assertSame(0, self::analysisOfTheFeed());
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }

    private static function analysisOfTheFeed(): int
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return (int) $connection->fetchOne('SELECT analysis_enabled FROM feed');
    }

    private static function edit(): string
    {
        return '/feeds/' . self::key() . '/edit';
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
