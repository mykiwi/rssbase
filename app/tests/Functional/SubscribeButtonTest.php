<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Repository\AccountArticleRepository;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

/**
 * The lines of a feed in the category "aggregator" propose "Subscribe" to the site that they name, when its pages
 * announce a feed that the reader does not follow.
 */
final class SubscribeButtonTest extends WebTestCase
{
    use FollowsAnAggregator;
    use GetsServices;

    private const string PROPOSAL = 'A story elsewhere: Subscribe to elsewhere.fake.test';

    public function testTheLineOfARelayedStoryProposesItsSiteWhereverTheLineShows(): void
    {
        self::followTheLinks();

        $this->signInAndFollow();

        $articles = $this->client->getCrawler();
        static::assertSame([self::PROPOSAL], self::proposals($articles));
        $id = self::story($articles);
        static::assertSame('Subscribe to elsewhere.fake.test', $articles->filter('#subscribe-' . $id)->attr('title'));
        static::assertSame('Subscribe', $articles->filter('[data-test="subscribe"]')->text());
        static::assertSame([self::PROPOSAL], self::proposals($this->client->request('GET', '/categories/aggregator')));
        static::assertSame(
            [self::PROPOSAL],
            self::proposals($this->client->request('GET', '/feeds/' . self::key(self::LINKS))),
        );
        foreach (Shelf::cases() as $shelf) {
            self::service(AccountArticleRepository::class)
                ->shelve(
                    Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                    [Uuid::fromString($id)],
                    $shelf,
                    new \DateTimeImmutable(),
                );
            static::assertSame([self::PROPOSAL], self::proposals($this->client->request('GET', '/' . $shelf->value)));
        }
        $this->client->request('GET', "/articles/{$id}");
        static::assertSame([self::PROPOSAL], self::proposals($this->client->request('GET', '/history')));
    }

    public function testTheFrenchSiteNamesTheSiteToo(): void
    {
        self::followTheLinks();

        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE, site: 'http://fr.localhost'),
            FakeAtProtoNetwork::ALICE_DID,
        );

        static::assertSame(
            ['A story elsewhere: S’abonner à elsewhere.fake.test'],
            self::proposals($this->client->getCrawler()),
        );
        self::assertSelectorTextSame('[data-test="subscribe"]', text: 'S’abonner');
    }

    public function testAPrivateSubscriptionToTheAggregatorProposesTheSiteToo(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::LINKS), [
            'feedUrl' => self::LINKS,
            'tags' => ['aggregator'],
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        self::publishTheLinks();

        $this->signInAndFollow();

        static::assertSame([self::PROPOSAL], self::proposals($this->client->getCrawler()));
    }

    public function testWithoutTheCategoryNoLineProposesASiteNeitherToItsReaderNorToAnotherReader(): void
    {
        self::followTheLinks();
        $this->signInAndFollow();
        static::assertSame([self::PROPOSAL], self::proposals($this->client->getCrawler()));

        self::followTheLinks(categories: ['News']);
        static::assertSame([], self::proposals($this->client->request('GET', '/feeds')));

        self::followTheLinks();
        FakeRepository::put(FakeAtProtoNetwork::BOB_DID, Subscription::COLLECTION, self::key(self::LINKS), [
            'feedUrl' => self::LINKS,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        $this->client->getCookieJar()->clear();
        $this->client->followRedirects(false);
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::BOB),
            FakeAtProtoNetwork::BOB_DID,
        );

        $bob = $this->client->request('GET', '/feeds');
        static::assertContains('A story elsewhere', $bob->filter('[data-test="article-title"]')->each(
            static fn(Crawler $title): string => $title->text(),
        ));
        static::assertSame([], self::proposals($bob));
    }

    public function testASiteWhosePagesAnnounceNoFeedIsNotProposed(): void
    {
        self::followTheLinks(feeds: []);

        $this->signInAndFollow();

        self::assertSelectorExists('[data-test="article-original"][href="' . self::STORY . '"]');
        static::assertSame([], self::proposals($this->client->getCrawler()));
    }

    public function testTheFeedOfTheHomePageIsProposedWhenThePageOfTheArticleAnnouncesNone(): void
    {
        self::followTheLinks(feeds: []);
        FakeWeb::page('https://elsewhere.fake.test/', ['Elsewhere' => self::ELSEWHERE]);

        $this->signInAndFollow();

        static::assertSame([self::PROPOSAL], self::proposals($this->client->getCrawler()));
    }

    public function testAReaderWhoFollowsAFeedThatThePageAnnouncesIsNotProposedItsSite(): void
    {
        self::followTheLinks();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::ELSEWHERE), [
            'feedUrl' => self::ELSEWHERE,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);

        $this->signInAndFollow();

        static::assertSame([], self::proposals($this->client->getCrawler()));
    }

    public function testAReaderWhoFollowsInPrivateAnotherFeedWhoseSiteHoldsTheStoryIsNotProposedIt(): void
    {
        self::followTheLinks();
        $comments = 'https://elsewhere.fake.test/comments.xml';
        FakeWeb::rssFeed($comments, title: 'Comments', site: 'https://www.elsewhere.fake.test/');
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key($comments), [
            'feedUrl' => $comments,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);

        $this->signInAndFollow();

        static::assertSame([], self::proposals($this->client->getCrawler()));
    }

    public function testAVideoOfAChannelThatTheReaderDoesNotFollowIsProposedBesideAnotherChannel(): void
    {
        $video = 'https://video.fake.test/watch?v=b1';
        $other = 'https://video.fake.test/feeds/videos.xml?channel_id=A';
        self::followTheLinks();
        FakeWeb::feed(
            self::LINKS,
            title: 'Links',
            items: [self::entry('A video', $video, new \DateTimeImmutable('-1 day'))],
            site: 'https://links.fake.test/',
        );
        FakeWeb::page($video, ['Channel B' => 'https://video.fake.test/feeds/videos.xml?channel_id=B']);
        FakeWeb::rssFeed($other, title: 'Channel A', site: 'https://video.fake.test/channel/A');
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key($other), [
            'feedUrl' => $other,
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);

        $this->signInAndFollow();

        static::assertSame(['A video: Subscribe to video.fake.test'], self::proposals($this->client->getCrawler()));
    }

    public function testASessionThatMayNotWriteSubscriptionsIsNotProposedASite(): void
    {
        self::followTheLinks();
        FakeAuthorizationServer::grantOnly('atproto');

        $this->signInAndFollow();

        self::assertSelectorExists('[data-test="article-original"][href="' . self::STORY . '"]');
        static::assertSame([], self::proposals($this->client->getCrawler()));
    }
}
