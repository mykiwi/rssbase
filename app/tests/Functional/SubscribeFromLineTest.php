<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\AtProto\Space\SpaceSupport;
use App\Repository\PrivateSubscriptionRepository;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * "Subscribe" of a line follows in private the feed that the page of its article announces, without leaving the list,
 * with "Undo". A failure writes nothing and says why.
 */
final class SubscribeFromLineTest extends WebTestCase
{
    use FollowsAnAggregator;
    use GetsServices;

    private const string PROPOSAL = 'A story elsewhere: Subscribe to elsewhere.fake.test';
    private const string REPOSITORY_ONLY = 'atproto repo:io.rssbase.feed.subscription';

    public function testSubscribeFollowsTheFeedInPrivateWithoutLeavingTheListAndUndoLeavesIt(): void
    {
        self::followTheLinks();
        $this->signInAndFollow();
        $list = $this->articles('aggregator');
        $id = self::story($list->render()->crawler());

        $subscribed = $list->call('subscribeToSite', ['id' => $id])->render()->crawler();

        static::assertSame('Subscribed privately to Elsewhere', self::message($subscribed));
        static::assertSame(
            'subscribe-' . $id,
            $subscribed->filter('[data-test="subscribed"]')->attr('data-dismiss-after-undo-value'),
        );
        static::assertSame([], self::proposals($subscribed));
        static::assertSame([self::key(self::ELSEWHERE)], array_keys(self::library()));
        static::assertSame([self::key(self::LINKS)], array_keys(self::repository()));

        $undone = $list->call('undoSubscription')->render()->crawler();

        static::assertSame([], self::library());
        static::assertCount(0, $undone->filter('[data-test="subscribed"]'));
        static::assertSame([self::PROPOSAL], self::proposals($undone));
    }

    public function testTheHistoryProposesTheSameAndItsMessageGoesWhenTheDelayPasses(): void
    {
        self::followTheLinks();
        $this->signInAndFollow();
        $this->client->request('GET', '/articles/' . self::story($this->client->getCrawler()));
        $history = $this->createLiveComponent('HistoryList', client: $this->client);

        $subscribed = $history
            ->call('subscribeToSite', ['id' => self::story($history->render()->crawler())])
            ->render()
            ->crawler();

        static::assertSame('Subscribed privately to Elsewhere', self::message($subscribed));
        static::assertSame([], self::proposals($subscribed));
        static::assertCount(
            0,
            $history->call('forgetSubscription')->render()->crawler()->filter('[data-test="subscribed"]'),
        );
        static::assertSame([self::key(self::ELSEWHERE)], array_keys(self::library()));
    }

    public function testAProviderWithoutSpacesKeepsTheSubscriptionInRssBaseAndSubscriptionsShowsItPrivate(): void
    {
        self::followTheLinks();
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signInAndFollow();
        $list = $this->articles();

        $list->call('subscribeToSite', ['id' => self::story($list->render()->crawler())]);

        static::assertSame('Subscribed privately to Elsewhere', self::message($list->render()->crawler()));
        $kept = self::service(PrivateSubscriptionRepository::class)
            ->findOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID));
        static::assertSame(
            [self::ELSEWHERE],
            array_map(static fn(Subscription $kept): string => $kept->feed->value, $kept),
        );
        $subscriptions = $this->client->request('GET', '/subscriptions');
        $line = $subscriptions
            ->filter('[data-test="feed"]')
            ->reduce(
                static fn(Crawler $line): bool => 'Elsewhere' === $line->filter('[data-test="feed-title"]')->text(),
            );
        static::assertSame('Private', $line->filter('[data-test="private-badge"]')->text());
        static::assertCount(0, $line->filter('[data-test="feed-category"]'));
    }

    public function testAFeedThatIsNoFeedOrNoLongerAnswersOrALookupTooManyWritesNothingAndSaysWhy(): void
    {
        self::followTheLinks();
        $this->signInAndFollow();
        $list = $this->articles();
        $id = self::story($list->render()->crawler());
        FakeWeb::page(self::ELSEWHERE);

        static::assertSame(
            'This page has no RSS or Atom feed to follow.',
            self::error($list->call('subscribeToSite', ['id' => $id])->render()->crawler()),
        );

        FakeAtProtoNetwork::makeUnreachable('elsewhere.fake.test');

        $failed = $list->call('subscribeToSite', ['id' => $id])->render()->crawler();

        static::assertSame('This address doesn’t answer. Check it, then try again.', self::error($failed));
        static::assertSame([self::PROPOSAL], self::proposals($failed));
        $factory = static::getContainer()->get('limiter.feed_lookups');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
        $limiter = $factory->create(FakeAtProtoNetwork::ALICE_DID);
        $limiter->consume($limiter->consume(0)->getRemainingTokens());

        static::assertSame(
            'You looked up many addresses in a short time. Wait a minute, then try again.',
            self::error($list->call('subscribeToSite', ['id' => $id])->render()->crawler()),
        );
        static::assertSame([], self::library());
    }

    public function testAMissingApprovalKeepsTheFeedForTheFormAndOffersToApproveAgain(): void
    {
        self::followTheLinks();
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signInAndFollow();
        $list = $this->articles();

        $failed = $list
            ->call('subscribeToSite', ['id' => self::story($list->render()->crawler())])
            ->render()
            ->crawler();

        static::assertStringContainsString('approve RssBase again', self::error($failed));
        static::assertCount(1, $failed->filter('[data-test="reauthorize"]'));
        static::assertSame([], self::library());
        $this->client->followRedirects(false);
        $this->client->submitForm('Approve again');
        FakeAuthorizationServer::store()->grantedScope = null;
        self::answer(
            $this->client,
            (string) $this->client->getResponse()->headers->get('Location'),
            FakeAtProtoNetwork::ALICE_DID,
        );
        self::assertRouteSame('subscriptions');
        static::assertSame(self::ELSEWHERE, $this->client->getCrawler()->filter('#address')->attr('value'));
        static::assertNotNull($this->client->getCrawler()->filter('[data-test="subscribe-private"]')->attr('checked'));
    }

    public function testAnAccountThatDoesNotAnswerWritesNothing(): void
    {
        self::followTheLinks();
        $this->signInAndFollow();
        $list = $this->articles();
        $id = self::story($list->render()->crawler());
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $failed = $list->call('subscribeToSite', ['id' => $id])->render()->crawler();

        static::assertSame(
            'Your account doesn’t answer right now, so the feed isn’t saved. Try again in a moment.',
            self::error($failed),
        );
        static::assertSame([], self::library());
    }

    public function testAnArticleWhoseLineProposesNothingChangesNothing(): void
    {
        self::followTheLinks(categories: ['News']);
        $this->signInAndFollow();
        $list = $this->articles();
        $lines = $list->render()->crawler()->filter('[data-test="article-title"]');
        $id = (string) preg_replace(
            '~^/articles/([^?]+).*$~',
            replacement: '$1',
            subject: (string) $lines->attr('href'),
        );

        $render = $list->call('subscribeToSite', ['id' => $id])->render()->crawler();

        static::assertCount(0, $render->filter('[data-test="subscribed"], [data-test="subscribe-error"]'));
        static::assertSame([], self::library());
        $this->client->catchExceptions(true);
        $this->client->request('GET', "/articles/{$id}/subscribe");
        self::assertResponseStatusCodeSame(404);
    }

    private static function message(Crawler $page): string
    {
        return $page->filter('[data-test="subscribed"] [data-slot="alert-description"]')->text();
    }

    private static function error(Crawler $page): string
    {
        return $page->filter('[data-test="subscribe-error"]')->text();
    }

    /**
     * @return array<string, mixed> the subscriptions of the repository of Alice, by key
     */
    private static function repository(): array
    {
        return FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
    }
}
