<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Repo\RepoClient;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSkyreader;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * An import that fails after a first batch: it is complete or it does not happen, whatever the PDS answered.
 */
final class ImportTakeBackTest extends KernelTestCase
{
    use RunsTheImport;

    public function testAFailingBatchTakesBackTheBatchesWrittenBeforeIt(): void
    {
        FakeSkyreader::followMany(RepoClient::MAX_WRITES + 1);
        FakeRepository::failWrite(2);

        $this->import();

        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertCount(1, $this->updates);
    }

    public function testABatchWrittenWithoutAnAnswerIsTakenBackWithTheOthers(): void
    {
        FakeSkyreader::followMany((2 * RepoClient::MAX_WRITES) + 1);
        FakeRepository::loseAnswerOf(2);

        $this->import();

        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertCount(1, $this->updates);
    }

    public function testAnImportWhoseLastAnswerIsLostIsComplete(): void
    {
        FakeSkyreader::followMany(RepoClient::MAX_WRITES + 1);
        FakeRepository::loseAnswerOf(2);

        $this->import();

        static::assertCount(201, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testASubscriptionMadeDuringTheImportStays(): void
    {
        FakeSkyreader::followMany(3);
        // Alice follows one of these feeds by hand while the import runs: the batch that holds its key fails.
        $manual = self::keyOf('https://feeds.example/2.xml');
        FakeRepository::beforeWrite(1, static fn() => FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $manual,
            ['feedUrl' => 'https://feeds.example/2.xml', 'createdAt' => '2026-11-24T10:00:00.000Z'],
        ));

        $this->import();

        static::assertSame(
            [$manual],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }
}
