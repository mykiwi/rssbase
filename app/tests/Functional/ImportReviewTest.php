<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Sending an OPML file, then the review of its new feeds, before anything reaches the account.
 */
final class ImportReviewTest extends WebTestCase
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

    public function testTheReviewShowsTheNewFeedsByFolderAndWritesNothing(): void
    {
        $followed = self::address('https://blog-b.fake.test/atom.xml');
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $followed->recordKey(), [
            'feedUrl' => $followed->value,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        $this->signIn();

        $crawler = $this->importFixture('freshrss.opml');

        self::assertRouteSame('subscriptions_import');
        static::assertSame(
            ['Blogs', 'Perso', 'News'],
            $crawler->filter('[data-test="import-folder"] h2')->each(static fn($folder): string => $folder->text()),
        );
        static::assertSame(
            ['Blog A', 'My letter', 'A site', 'Gone'],
            $crawler
                ->filter('[data-test="import-line"] p:first-child')
                ->each(static fn($line): string => $line->text()),
        );
        static::assertCount(4, $crawler->filter('[data-test="import-choice-public"]:checked'));
        static::assertCount(1, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testALineWithoutAValidAddressIsCounted(): void
    {
        $this->signIn();

        $this->importOpml(
            '<outline text="A" xmlUrl="https://a.fake.test/feed.xml"/><outline text="B" xmlUrl="ftp://b.fake.test/"/>',
        );

        self::assertSelectorTextSame(
            '[data-test="import-invalid"]',
            text: '1 line of the file has no valid feed address and is left out.',
        );
    }

    #[TestWith(['<outline text="Only a folder"/>', 'This file lists no feed.'])]
    #[TestWith([
        '<outline text="A" xmlUrl="https://blog.fake.test/feed.xml"/>',
        'You already follow every feed of this file.',
    ])]
    public function testAFileWithoutANewFeedIsRefused(string $outlines, string $message): void
    {
        $address = self::address('https://blog.fake.test/feed.xml');
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $address->recordKey(), [
            'feedUrl' => $address->value,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        $this->signIn();

        $this->importOpml($outlines);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('[data-test="import-error"]', $message);
    }

    public function testAFileThatIsNoOpmlIsRefused(): void
    {
        $this->signIn();

        $this->importFile(\dirname(__DIR__) . '/Fixtures/opml/../../bootstrap.php');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-error"]', text: 'This file isn’t an OPML file.');
    }

    public function testAFileLargerThanTwoMegabytesIsRefused(): void
    {
        $this->signIn();
        $outline = '<outline text="A folder with a long name to fill the file"/>';

        $this->importOpml(str_repeat($outline, times: 40_000));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-error"]', text: 'This file is too large');
    }

    private static function address(string $address): FeedAddress
    {
        return FeedAddress::tryFrom($address) ?? throw new \LogicException();
    }
}
