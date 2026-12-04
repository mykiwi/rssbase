<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A feed of an import whose opening fails, as the site does not answer or as its reading throws: the import still
 * ends, and the address of a private feed stays out of the logs and of Sentry.
 */
final class ImportFailureTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use WritesTheImport;

    /** A token that nothing else in the logs holds. */
    private const string LETTER = 'https://letter.fake.test/feed?token=s3cr3t-of-an-import';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeSentryTransport::reset();
    }

    public function testALineWhoseReadingThrowsIsWrittenAsFailingAndTheImportEnds(): void
    {
        FakeWeb::feed(self::LETTER, title: 'Letter', items: [['guid' => 'l-1', 'description' => '<p>A letter</p>']]);
        // The file of the contents of the feed cannot be opened: its first reading throws.
        mkdir(self::articlesDirectory() . '/' . self::key(self::LETTER) . '.db', recursive: true);
        $this->signIn();
        $this->importOpml('<outline text="Letter" xmlUrl="' . self::LETTER . '"/>');
        $this->startImport([self::LETTER => 'private']);

        $page = $this->write();

        static::assertSame('Import done', $page->filter('[data-test="import-summary"] h2')->text());
        static::assertSame(
            [self::key(self::LETTER)],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        self::assertNoTraceOfTheAddress();
    }

    public function testAPrivateFeedThatDoesNotAnswerLeavesItsAddressOutOfTheLogsAndOfSentry(): void
    {
        $this->signIn();
        $this->importOpml('<outline text="Letter" xmlUrl="' . self::LETTER . '"/>');
        $this->startImport([self::LETTER => 'private']);

        $this->write();

        static::assertCount(1, FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        self::assertNoTraceOfTheAddress();
    }

    /**
     * The log file of the tests receives the entries of a request once one is an error, as in production.
     */
    private static function assertNoTraceOfTheAddress(): void
    {
        $directory = self::getContainer()->getParameter('kernel.logs_dir');
        static::assertIsString($directory);
        $logs = "{$directory}/test.log";
        static::assertStringNotContainsString(
            's3cr3t-of-an-import',
            is_file($logs) ? (string) file_get_contents($logs) : '',
        );
        static::assertStringNotContainsString(
            's3cr3t-of-an-import',
            serialize([
                FakeSentryTransport::events(),
                FakeSentryTransport::logMessages(),
            ]),
        );
    }

    private static function articlesDirectory(): string
    {
        $directory = \is_string($_SERVER['ARTICLES_DIR'] ?? null) ? $_SERVER['ARTICLES_DIR'] : '';
        foreach (['kernel.project_dir', 'kernel.environment'] as $parameter) {
            $value = self::getContainer()->getParameter($parameter);
            $directory = str_replace("%{$parameter}%", \is_string($value) ? $value : '', $directory);
        }

        return $directory;
    }
}
