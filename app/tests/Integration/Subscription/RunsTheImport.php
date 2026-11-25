<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Repo\RepoClient;
use App\Feed\FeedAddress;
use App\Mercure\AccountHub;
use App\Subscription\FollowedFeeds;
use App\Subscription\Import\ImportFromSkyreader;
use App\Subscription\Import\ImportFromSkyreaderHandler;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeTokens;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

/**
 * The import of Alice, run by its handler against the fake network, with a hub that keeps what it publishes. The
 * readings of the imported feeds announce their end on the hub of the container.
 *
 * @require-extends KernelTestCase
 */
trait RunsTheImport
{
    private MockHttpClient $http;

    /** @var list<Update> */
    private array $updates = [];

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->http = new MockHttpClient(new FakeAtProtoNetwork());
        $this->updates = [];
    }

    private function import(): void
    {
        $this->handler()(new ImportFromSkyreader(FakeAtProtoNetwork::pds(), FakeTokens::ofAlice($this->http)));
    }

    private function handler(): ImportFromSkyreaderHandler
    {
        $hub = new MockHub(
            'https://hub.fake.test/.well-known/mercure',
            new StaticTokenProvider('token'),
            function (Update $update): string {
                $this->updates[] = $update;

                return 'urn:uuid:update';
            },
        );

        $followedFeeds = self::getContainer()->get(FollowedFeeds::class);
        static::assertInstanceOf(FollowedFeeds::class, $followedFeeds);

        return new ImportFromSkyreaderHandler(
            new RepoClient($this->http),
            $followedFeeds,
            new AccountHub($hub, new NullLogger()),
            new NullLogger(),
        );
    }

    private static function keyOf(string $address): string
    {
        return (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
    }
}
