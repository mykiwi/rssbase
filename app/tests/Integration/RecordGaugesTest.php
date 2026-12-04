<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Metrics\RecordGauges;
use App\Metrics\RecordGaugesHandler;
use App\Repository\AccountRepository;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The gauges of the accounts. RefreshDueFeedsTest checks the gauge of the feeds.
 */
final class RecordGaugesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsTheReading;

    protected function setUp(): void
    {
        self::resetTheReading();
        // The accounts stay from a test to the next, in the database of the process of the suite.
        self::service(Connection::class)->executeStatement('DELETE FROM account');
        FakeSentryTransport::reset();
    }

    public function testTheAccountsCountAllTheAccountsAndTheConnectedOnesTheAccountsSeenInTheLastHour(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        $accounts = self::service(AccountRepository::class);
        foreach (['now', 'earlier', 'never'] as $name) {
            $accounts->recordLogin(
                Did::fromString("did:plc:gauge{$name}234567abcdefg"),
                Handle::fromString("{$name}.fake.test"),
            );
        }
        $accounts->recordVisit(Did::fromString('did:plc:gaugeearlier234567abcdefg'), $clock->now());
        $clock->sleep(3601);
        $accounts->recordVisit(Did::fromString('did:plc:gaugenow234567abcdefg'), $clock->now());

        self::service(RecordGaugesHandler::class)(new RecordGauges());
        \Sentry\traceMetrics()->flush();

        static::assertSame(3, FakeSentryTransport::gauge('account.count'));
        static::assertSame(1, FakeSentryTransport::gauge('account.connected'));
    }
}
