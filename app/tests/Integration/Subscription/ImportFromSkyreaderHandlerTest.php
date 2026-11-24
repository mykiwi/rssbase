<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\Repo\RepoClient;
use App\Repository\AccountRepository;
use App\Subscription\Import\ImportFromSkyreader;
use App\Subscription\Import\SkyreaderSelection;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use App\Tests\Fake\FakeTokens;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportFromSkyreaderHandlerTest extends KernelTestCase
{
    use ResetsTheReading;
    use RunsTheImport;

    public function testTheRssFeedsOfSkyreaderAreCopiedIntoTheCollectionOfRssBase(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null, 'https://b.example/feed' => 'atproto.shares']);
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            SkyreaderSelection::COLLECTION,
            key: '3m6tidextra22',
            value: [
                'feedUrl' => 'https://c.example/feed',
                'customTitle' => 'Mine',
                'createdAt' => '2026-11-21T10:00:00.000Z',
            ],
        );

        $this->import();

        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        $imported = [self::keyOf('https://a.example/feed'), self::keyOf('https://c.example/feed')];
        sort($imported);
        static::assertSame($imported, array_keys($records));
        static::assertSame(
            [
                '$type' => Subscription::COLLECTION,
                'feedUrl' => 'https://c.example/feed',
                'title' => 'Mine',
                'createdAt' => '2026-11-21T10:00:00.000Z',
            ],
            $records[self::keyOf('https://c.example/feed')] ?? null,
        );
        // Skyreader keeps its records: RssBase never writes them.
        static::assertCount(3, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, SkyreaderSelection::COLLECTION));
    }

    public function testMoreFeedsThanABatchHoldsAreWrittenInSeveralBatches(): void
    {
        FakeSkyreader::followMany(RepoClient::MAX_WRITES + 1);

        $this->import();

        static::assertCount(201, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        // The first request asks for the nonce of the PDS, then come the two batches.
        static::assertCount(3, array_keys(
            FakeAtProtoNetwork::requests(),
            'POST ' . FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.repo.applyWrites',
            strict: true,
        ));
    }

    public function testAnAccountThatHasSubscriptionsInRssBaseImportsNothing(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, key: 'known', value: [
            'feedUrl' => 'https://known.example/feed',
            'createdAt' => '2026-11-01T10:00:00Z',
        ]);

        $this->import();

        static::assertSame(
            ['known'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testARefusedWriteImportsNothingAndSaysNothing(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeAuthorizationServer::grantOnly('atproto');

        $this->import();

        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testThePageHearsOfTheEndOfTheImportWhenThePdsDoesNotAnswer(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        $tokens = FakeTokens::ofAlice($this->http);
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $this->handler()(new ImportFromSkyreader(FakeAtProtoNetwork::pds(), $tokens));

        static::assertCount(1, $this->updates);
        static::assertSame(['urn:rssbase:import:' . FakeAtProtoNetwork::ALICE_DID], $this->updates[0]->getTopics());
        static::assertTrue($this->updates[0]->isPrivate());
    }

    public function testTheImportedFeedsAreReadAndThePageHearsOfEachReading(): void
    {
        FakeSkyreader::follow(['https://a.example/feed' => null]);
        FakeWeb::feed('https://a.example/feed', title: 'A', items: [['guid' => '1', 'title' => 'Imported']]);
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $root = self::getContainer()->getParameter('kernel.project_dir');
        self::resetTheReading($connection, (\is_string($root) ? $root : '') . '/var/articles_test');
        // The login recorded the account before it started the import.
        $accounts = self::getContainer()->get(AccountRepository::class);
        static::assertInstanceOf(AccountRepository::class, $accounts);
        $accounts->recordLogin(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            Handle::fromString(FakeAtProtoNetwork::ALICE),
        );

        $this->import();

        static::assertSame(['Imported'], $connection->fetchFirstColumn('SELECT title FROM article'));
        static::assertCount(1, FakeHub::updates());
    }
}
