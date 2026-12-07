<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\Feed\FeedAddress;
use App\Repository\AccountFeedRows;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A session that no longer reads the library still knows its feeds through the index: the address of one of them is
 * refused as a new address, and never written in the public repository; a category of one of them asks for the
 * approval before it changes.
 */
final class EditAddressLibraryTest extends WebTestCase
{
    use GetsServices;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string PUBLIC = 'https://letters.fake.test/feed.xml';
    private const string PRIVATE = 'https://secret.fake.test/feed.xml?token=s3cr3t';

    public function testTheAddressOfAFeedFollowedInPrivateIsRefusedWithoutTheAccessToTheLibrary(): void
    {
        $this->signInWithoutTheLibrary();

        $this->client->request('GET', '/feeds/' . self::key(self::PUBLIC) . '/edit');
        $form = $this->client->getCrawler()->filter('[data-test="edit"]');
        $this->client->request('POST', (string) $form->attr('action'), [
            '_csrf_token' => $form->filter('[name="_csrf_token"]')->attr('value'),
            'title' => '',
            'address' => self::PRIVATE,
            'categories' => [],
            'visibility' => 'public',
        ]);

        static::assertResponseStatusCodeSame(422);
        static::assertSame(
            'You already follow this feed.',
            $this->client->getCrawler()->filter('[data-test="edit-error"]')->text(),
        );
        static::assertSame(
            [self::key(self::PUBLIC)],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testARenameThatAPrivateFeedCannotTakeAsksForTheApproval(): void
    {
        $this->signInWithoutTheLibrary();
        $this->client->request('GET', '/categories/Paid/edit');

        $this->client->submitForm('Rename', ['to' => 'Letters']);

        static::assertResponseStatusCodeSame(422);
        static::assertStringContainsString(
            'approve',
            $this->client->getCrawler()->filter('[data-test="category-error"]')->text(),
        );
        static::assertCount(1, $this->client->getCrawler()->filter('[data-test="reauthorize"]'));
    }

    /**
     * Alice follows a public feed, and a private one in "Paid" that a visit able to read the library indexed, then
     * signs in with the permissions that RssBase asked for before it updated the records of the library.
     */
    private function signInWithoutTheLibrary(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::PRIVATE, title: 'Secret');
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::PUBLIC), [
            'feedUrl' => self::PUBLIC,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::PRIVATE), [
            'feedUrl' => self::PRIVATE,
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
        // A session approved before RssBase asked to update the records of the library, whose index still holds the
        // private feed from a visit that could read it.
        FakeAuthorizationServer::grantOnly(
            'atproto repo:io.rssbase.feed.subscription space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=delete&manage=create',
        );
        $this->signIn();
        $private = FeedAddress::tryFrom(self::PRIVATE) ?? throw new \LogicException();
        self::service(AccountFeedRows::class)
            ->addImported(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                [new Subscription(
                    $private,
                    'Secret',
                    null,
                    new \DateTimeImmutable('2026-11-20'),
                    Copies::one(Place::Space, $private->recordKey()),
                    null,
                    Categories::of(['Paid']),
                )],
                new \DateTimeImmutable(),
            );
    }

    private static function key(string $feed): string
    {
        return (FeedAddress::tryFrom($feed) ?? throw new \LogicException())->recordKey();
    }
}
