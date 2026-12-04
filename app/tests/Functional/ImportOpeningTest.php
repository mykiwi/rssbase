<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The worker opens each feed of a validated import, as the form of "Subscriptions" would, and reads it at once. The
 * transports are synchronous in the tests: the validation opens every line.
 */
final class ImportOpeningTest extends WebTestCase
{
    use ImportsAFile;
    use ResetsRateLimiters;
    use ResetsTheReading;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testEachFeedIsOpenedOnceAndReadBeforeAnythingIsWritten(): void
    {
        FakeWeb::feed(
            'https://blog-a.fake.test/feed.xml',
            title: 'The blog A',
            items: [
                ['guid' => 'a-1', 'title' => 'First'],
                ['guid' => 'a-2', 'title' => 'Second'],
            ],
            site: 'https://blog-a.fake.test/',
        );
        FakeWeb::redirect('https://old.fake.test/feed.xml', to: 'https://new.fake.test/feed.xml');
        FakeWeb::rssFeed('https://new.fake.test/feed.xml', title: 'Moved', site: 'https://new.fake.test/');
        $this->signIn();
        $this->importFixture('miniflux.opml');

        $this->startImport();

        static::assertSame(
            [
                [
                    'https://blog-a.fake.test/feed.xml',
                    'opened',
                    'https://blog-a.fake.test/feed.xml',
                    'The blog A',
                    null,
                ],
                [
                    'https://blog-b.fake.test/atom.xml',
                    'failed',
                    'https://blog-b.fake.test/atom.xml',
                    'Blog B',
                    'unreachable',
                ],
                ['https://old.fake.test/feed.xml', 'opened', 'https://new.fake.test/feed.xml', 'Moved', null],
            ],
            self::lines(),
        );
        static::assertSame(2, self::articlesOf('https://blog-a.fake.test/feed.xml'));
        static::assertCount(1, array_filter(
            FakeAtProtoNetwork::requests(),
            static fn(string $request): bool => 'GET https://blog-a.fake.test/feed.xml' === $request,
        ));
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testThePageOfASiteLeadsToTheFeedItAnnounces(): void
    {
        FakeWeb::page('https://site.fake.test/', feeds: ['The site' => '/feed.xml']);
        FakeWeb::rssFeed('https://site.fake.test/feed.xml', title: 'The site', site: 'https://site.fake.test/');
        FakeWeb::page('https://two.fake.test/', feeds: ['Posts' => '/posts.xml', 'Comments' => '/comments.xml']);
        $this->signIn();
        $this->importOpml(
            '<outline text="Site" xmlUrl="https://site.fake.test/"/><outline text="Two" xmlUrl="https://two.fake.test/"/>',
        );

        $this->startImport();

        static::assertSame(
            [
                ['https://site.fake.test/', 'opened', 'https://site.fake.test/feed.xml', 'The site', null],
                ['https://two.fake.test/',  'failed', 'https://two.fake.test/',          'Two',      'unreadable'],
            ],
            self::lines(),
        );
    }

    public function testAPrivateFeedIsMarkedForTheErasureOfTheForgottenFeeds(): void
    {
        FakeWeb::rssFeed('https://letter.fake.test/feed?token=s3cr3t', title: 'Letter');
        FakeWeb::rssFeed('https://open.fake.test/feed.xml', title: 'Open');
        $this->signIn();
        $this->importOpml(
            '<outline text="Letter" xmlUrl="https://letter.fake.test/feed?token=s3cr3t"/>'
            . '<outline text="Open" xmlUrl="https://open.fake.test/feed.xml"/>',
        );

        $this->startImport(['https://letter.fake.test/feed?token=s3cr3t' => 'private']);

        static::assertSame(
            ['https://letter.fake.test/feed?token=s3cr3t' => 1, 'https://open.fake.test/feed.xml' => 0],
            array_map(
                intval(...),
                self::connection()->fetchAllKeyValue('SELECT url, was_private FROM feed ORDER BY url'),
            ),
        );
    }

    public function testAFeedReadInTheLastMinutesKeepsWhatThatReadingFound(): void
    {
        FakeWeb::feed('https://shared.fake.test/feed.xml', title: 'Shared', items: [['guid' => 's-1']]);
        $address = FeedAddress::tryFrom('https://shared.fake.test/feed.xml') ?? throw new \LogicException();
        self::connection()
            ->executeStatement("INSERT INTO feed (record_key, url, next_fetch_at, last_fetched_at) VALUES (?, ?, datetime('now', '+1 hour'), ?)", [
                $address->recordKey(),
                $address->value,
                new \DateTimeImmutable()->format('Y-m-d H:i:s'),
            ]);
        $this->signIn();
        $this->importOpml('<outline text="Shared" xmlUrl="https://shared.fake.test/feed.xml"/>');

        $this->startImport();

        static::assertSame(0, self::articlesOf('https://shared.fake.test/feed.xml'));
        static::assertSame('opened', self::lines()[0][1]);
    }

    /**
     * @return list<array{string, string, ?string, ?string, ?string}> the address of the file, the state, the address
     *                                                               found, the title and the failure of each line
     */
    private static function lines(): array
    {
        /** @var list<array{address: string, state: string, feed_address: ?string, feed_title: ?string, failure: ?string}> $rows */
        $rows = self::connection()
            ->fetchAllAssociative(
                'SELECT address, state, feed_address, feed_title, failure FROM opml_import_line ORDER BY position',
            );

        return array_map(static fn(array $row): array => [
            $row['address'],
            $row['state'],
            $row['feed_address'],
            $row['feed_title'],
            $row['failure'],
        ], $rows);
    }

    private static function articlesOf(string $feed): int
    {
        return (int) self::connection()
            ->fetchOne('SELECT COUNT(*) FROM article JOIN feed ON feed.feed_id = article.feed_id WHERE feed.url = ?', [
                $feed,
            ]);
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
