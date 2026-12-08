<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Repository\FeedRepository;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command that turns on or off the analysis of the new articles of a feed by a language model.
 */
final class FeedAnalysisCommandTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private const string FEED = 'https://blog.fake.test/feed.xml';

    protected function setUp(): void
    {
        self::bootKernel();
        self::resetTheReading();
        $address = FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException();
        self::service(FeedRepository::class)->addMissing([$address], new \DateTimeImmutable());
    }

    public function testAFeedStartsWithoutAnalysisAndTheCommandTurnsItOnThenOff(): void
    {
        static::assertSame(0, self::analysisOfTheFeed());

        static::assertSame(Command::SUCCESS, self::runTheCommand('on', self::FEED)->getStatusCode());
        static::assertSame(1, self::analysisOfTheFeed());

        static::assertSame(Command::SUCCESS, self::runTheCommand('off', self::FEED)->getStatusCode());
        static::assertSame(0, self::analysisOfTheFeed());
    }

    public function testAFeedThatRssBaseDoesNotKnowFails(): void
    {
        $tester = self::runTheCommand('on', 'https://unknown.fake.test/feed.xml');

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('RssBase does not know this feed.', $tester->getDisplay());
        static::assertSame(0, self::analysisOfTheFeed());
    }

    public function testAStateOtherThanOnOrOffChangesNothing(): void
    {
        static::assertSame(Command::INVALID, self::runTheCommand('yes', self::FEED)->getStatusCode());
        static::assertSame(0, self::analysisOfTheFeed());
    }

    private static function runTheCommand(string $state, string $address): CommandTester
    {
        $kernel = self::$kernel ?? throw new \LogicException('The kernel is not booted.');
        $tester = new CommandTester(new Application($kernel)->find('app:feed:analysis'));
        $tester->execute(['state' => $state, 'address' => $address]);

        return $tester;
    }

    private static function analysisOfTheFeed(): int
    {
        return (int) self::service(Connection::class)->fetchOne('SELECT analysis_enabled FROM feed');
    }
}
