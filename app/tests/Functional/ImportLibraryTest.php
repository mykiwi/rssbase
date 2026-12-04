<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRows;
use App\Repository\FeedRepository;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A feed that the account follows in its library counts as followed, even for a session that may not read the
 * library: an import never offers it again, nor writes it in public.
 */
final class ImportLibraryTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use WritesTheImport;

    private const string LETTER = 'https://letter.fake.test/feed?token=s3cr3t';
    private const string OPEN = 'https://open.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::LETTER, title: 'Letter');
        FakeWeb::rssFeed(self::OPEN, title: 'Open');
        // The provider serves spaces, but the session may not read the library.
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
    }

    public function testAFeedOfTheLibraryThatTheSessionMayNotReadIsNotOfferedAgain(): void
    {
        $this->signIn();
        self::followInTheLibrary(self::LETTER);

        $crawler = $this->importOpml(self::outlines());

        static::assertSame(
            [self::OPEN],
            $crawler->filter('[data-test="import-line"] p:last-child')->each(static fn($line): string => $line->text()),
        );
    }

    public function testAFeedThatEntersTheLibraryDuringTheImportIsNotWrittenInPublic(): void
    {
        $this->signIn();
        $this->importOpml(self::outlines());
        $this->startImport();
        self::followInTheLibrary(self::LETTER);

        $this->write();

        static::assertSame(
            [self::key(self::OPEN)],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    private static function outlines(): string
    {
        return (
            '<outline text="Letter" xmlUrl="' . self::LETTER . '"/><outline text="Open" xmlUrl="' . self::OPEN . '"/>'
        );
    }

    /**
     * A feed of the library of Alice, as a session that could read it indexed it.
     */
    private static function followInTheLibrary(string $address): void
    {
        $feed = FeedAddress::tryFrom($address) ?? throw new \LogicException();
        $feeds = self::getContainer()->get(FeedRepository::class);
        static::assertInstanceOf(FeedRepository::class, $feeds);
        $feeds->addMissing([$feed], new \DateTimeImmutable());
        $rows = self::getContainer()->get(AccountFeedRows::class);
        static::assertInstanceOf(AccountFeedRows::class, $rows);
        $rows->write(Did::fromString(FakeAtProtoNetwork::ALICE_DID), [
            $feed->recordKey() => new Subscription(
                $feed,
                'Letter',
                null,
                new \DateTimeImmutable(),
                Copies::one(Place::Space, $feed->recordKey()),
            ),
        ]);
    }
}
