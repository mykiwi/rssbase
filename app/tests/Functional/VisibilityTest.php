<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * The visibility of one subscription on "Subscriptions": private at once, public after a confirmation that shows the
 * address.
 */
final class VisibilityTest extends WebTestCase
{
    use InteractsWithLiveComponents;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string FEED = 'https://letters.fake.test/feed.xml?token=s3cr3t';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAPublicSubscriptionBecomesPrivateAtOnce(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        $this->signIn();

        $render = $this->feedList()->call('makePrivate', ['key' => self::key()])->render();

        static::assertSame('Private', $render->crawler()->filter('[data-test="private-badge"]')->text());
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame(
            [self::key()],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testMakingASubscriptionPublicShowsItsAddressAndItsCategoriesFirst(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), [
            ...self::VALUE,
            'tags' => ['Paid'],
        ]);
        $this->signIn();
        $component = $this->feedList();

        $confirm = $component->call('confirmPublic', ['key' => self::key()])->render()->crawler();
        static::assertSame(self::FEED, $confirm->filter('[data-test="confirm-address"]')->text());
        static::assertSame(
            'Its category becomes public too: Paid',
            $confirm->filter('[data-test="confirm-categories"]')->text(),
        );
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $render = $component->call('makePublic', ['key' => self::key()])->render()->crawler();
        static::assertCount(0, $render->filter('[data-test="private-badge"]'));
        static::assertSame(
            [self::key()],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAPublicCopyWrittenMeanwhileDoesNotStopThePublication(): void
    {
        $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);

        $render = $this->feedList()->call('makePublic', ['key' => self::key()])->render()->crawler();

        static::assertCount(0, $render->filter('[data-test="private-badge"]'));
        static::assertSame(
            [self::key()],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testCancellingTheConfirmationChangesNothing(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        $this->signIn();

        $render = $this
            ->feedList()
            ->call('confirmPublic', ['key' => self::key()])
            ->call('confirmPublic')
            ->render()
            ->crawler();

        static::assertCount(0, $render->filter('[data-test="confirm-public"]'));
        static::assertSame('Private', $render->filter('[data-test="private-badge"]')->text());
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAProviderWithoutSpacesKeepsItAndOffersTheExportAtOnce(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn();

        $render = $this->feedList()->call('makePrivate', ['key' => self::key()])->render()->crawler();

        static::assertStringContainsString('kept by RssBase', $render->filter('[data-test="feeds-notice"]')->text());
        static::assertSame('Private', $render->filter('[data-test="private-badge"]')->text());
        static::assertCount(1, $render->filter('[data-test="export"]'));
    }

    /**
     * A session approved before RssBase asked to update the records of the library is asked again.
     */
    #[TestWith(['atproto repo:io.rssbase.feed.subscription'])]
    #[TestWith([
        'atproto repo:io.rssbase.feed.subscription space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=delete&manage=create',
    ])]
    public function testASessionWithoutTheAccessIsAskedToApproveAgain(string $granted): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(), self::VALUE);
        FakeAuthorizationServer::grantOnly($granted);
        $this->signIn();

        $render = $this->feedList()->call('makePrivate', ['key' => self::key()])->render()->crawler();

        static::assertStringContainsString(
            'approve RssBase again',
            $render->filter('[data-test="feeds-error"]')->text(),
        );
        static::assertCount(1, $render->filter('[data-test="reauthorize"]'));
        static::assertSame(
            [self::key()],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    private const array VALUE = [
        'feedUrl' => self::FEED,
        'title' => 'Letters',
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    private function feedList(): TestLiveComponent
    {
        return $this->createLiveComponent('FeedList', client: $this->client);
    }

    private static function key(): string
    {
        return (FeedAddress::tryFrom(self::FEED) ?? throw new \LogicException())->recordKey();
    }
}
