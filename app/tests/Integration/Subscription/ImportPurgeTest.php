<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use App\Feed\Refresh\ForgottenFeeds;
use App\Repository\AccountRepository;
use App\Repository\FeedRepository;
use App\Repository\OpmlImportLineRepository;
use App\Repository\OpmlImportRepository;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\OpmlFeed;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What the beat of the worker erases of the imports: the reviews left for a day, and the private feeds that an import
 * no longer has to write.
 */
final class ImportPurgeTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private const string LETTERS = 'https://letters.fake.test/feed.xml?token=s3cr3t';

    protected function setUp(): void
    {
        self::resetTheReading();
        foreach ([
            FakeAtProtoNetwork::ALICE => FakeAtProtoNetwork::ALICE_DID,
            FakeAtProtoNetwork::BOB => FakeAtProtoNetwork::BOB_DID,
        ] as $handle => $did) {
            self::service(AccountRepository::class)->recordLogin(Did::fromString($did), Handle::fromString($handle));
        }
    }

    public function testAPrivateFeedThatAnImportStillHasToWriteIsSparedUntilItsLineLeaves(): void
    {
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        $address = self::address();
        self::service(OpmlImportRepository::class)
            ->review($alice, [new OpmlFeed($address, 'Letters', null)], invalid: 0, now: new \DateTimeImmutable());
        [$line] = self::service(OpmlImportRepository::class)->start($alice, new \DateTimeImmutable(), first: 10);
        self::service(FeedRepository::class)->addMissing([$address], new \DateTimeImmutable());
        self::service(FeedRepository::class)->markPrivate([$address->recordKey()]);
        self::service(OpmlImportLineRepository::class)
            ->markFailed($line, $address->recordKey(), FeedFailure::Unreachable);

        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([self::LETTERS], self::feeds());

        self::service(OpmlImportLineRepository::class)->remove([$line]);
        self::service(ForgottenFeeds::class)->erase();

        static::assertSame([], self::feeds());
    }

    public function testAReviewLeftForADayGoesAndAnImportThatRunsStays(): void
    {
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        $bob = Did::fromString(FakeAtProtoNetwork::BOB_DID);
        $dayAndHourAgo = new \DateTimeImmutable('-25 hours');
        $imports = self::service(OpmlImportRepository::class);
        $imports->review($alice, [new OpmlFeed(self::address(), 'Letters', null)], invalid: 0, now: $dayAndHourAgo);
        $imports->review($bob, [new OpmlFeed(self::address(), 'Letters', null)], invalid: 0, now: $dayAndHourAgo);
        $imports->start($bob, $dayAndHourAgo, first: 10);

        self::service(ForgottenFeeds::class)->erase();

        static::assertNull($imports->stateOf($alice));
        static::assertSame(ImportState::Running, $imports->stateOf($bob));
        static::assertSame(
            1,
            (int) self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM opml_import_line'),
        );
    }

    private static function address(): FeedAddress
    {
        return FeedAddress::tryFrom(self::LETTERS) ?? throw new \LogicException();
    }

    /**
     * @return list<string>
     */
    private static function feeds(): array
    {
        /** @var list<string> */
        return self::service(Connection::class)->fetchFirstColumn('SELECT url FROM feed ORDER BY url');
    }
}
