<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Space\SpaceSupport;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeSpaces;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * "Subscribe" of a line whose page announces several feeds leads to "Choose a feed", which follows the checked one in
 * private and leads back to the list.
 */
final class ChooseASiteFeedTest extends WebTestCase
{
    use FollowsAnAggregator;

    private const string COMMENTS = 'https://elsewhere.fake.test/comments.xml';

    public function testSeveralFeedsLeadToChooseAFeedWhichFollowsTheCheckedOneAndLeadsBackToTheList(): void
    {
        self::followTheLinks(feeds: ['Elsewhere' => self::ELSEWHERE, 'Comments' => self::COMMENTS]);
        $this->signInAndFollow();
        $list = $this->articles('aggregator');
        $id = self::story($list->render()->crawler());
        $this->client->followRedirects(false);

        $list->call('subscribeToSite', ['id' => $id]);

        $choose = "/articles/{$id}/subscribe?from=category:aggregator";
        static::assertSame($choose, $list->response()->headers->get('Location'));
        static::assertSame([], self::library());
        $page = $this->client->request('GET', $choose);
        static::assertSame(
            [self::ELSEWHERE, self::COMMENTS],
            $page->filter('[data-test="candidate"]')->each(static fn(Crawler $radio): ?string => $radio->attr('value')),
        );
        static::assertSame('category:aggregator', $page->filter('input[name="back"]')->attr('value'));
        static::assertSame('1', $page->filter('input[name="private"]')->attr('value'));
        static::assertSame('/categories/aggregator', $page->filter('[data-test="choose-back"]')->attr('href'));

        $this->client->submitForm('Follow this feed', ['feed' => self::COMMENTS]);

        self::assertResponseRedirects('/categories/aggregator', expectedCode: 303);
        static::assertSame([self::key(self::COMMENTS)], array_keys(self::library()));
        $back = $this->client->followRedirect();
        static::assertSame('Subscribed privately to Comments', self::message($back));
        static::assertSame(
            'subscribe-' . $id,
            $back->filter('[data-test="subscribed"]')->attr('data-dismiss-after-undo-value'),
        );
        static::assertSame([], self::proposals($back));
        static::assertCount(
            0,
            $this->client->request('GET', '/categories/aggregator')->filter('[data-test="subscribed"]'),
        );
    }

    public function testWithoutSpacesTheListShowsTheMessageAndNoNoticeWaitsForAnotherPage(): void
    {
        self::followTheLinks(feeds: ['Elsewhere' => self::ELSEWHERE, 'Comments' => self::COMMENTS]);
        FakeSpaces::serve(SpaceSupport::Absent);
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signInAndFollow();
        $id = self::story($this->client->getCrawler());
        $this->client->request('GET', "/articles/{$id}");
        $this->client->request('GET', "/articles/{$id}/subscribe?from=history");

        $back = $this->client->submitForm('Follow this feed', ['feed' => self::ELSEWHERE]);

        self::assertRouteSame('history');
        static::assertSame('Subscribed privately to Elsewhere', self::message($back));
        static::assertCount(0, $back->filter('[data-test="subscriptions-notice"]'));
        static::assertCount(
            0,
            $this->client->request('GET', '/subscriptions')->filter('[data-test="subscriptions-notice"]'),
        );
    }

    public function testChooseAFeedFromAnUnknownListLeadsBackToSubscriptions(): void
    {
        self::followTheLinks(feeds: ['Elsewhere' => self::ELSEWHERE, 'Comments' => self::COMMENTS]);
        $this->signInAndFollow();
        $id = self::story($this->client->getCrawler());

        $page = $this->client->request('GET', "/articles/{$id}/subscribe?from=https://evil.fake.test/");

        static::assertCount(0, $page->filter('input[name="back"]'));
        static::assertSame('/subscriptions', $page->filter('[data-test="choose-back"]')->attr('href'));
        $this->client->submitForm('Follow this feed');
        self::assertRouteSame('subscriptions');
        static::assertSame([self::key(self::ELSEWHERE)], array_keys(self::library()));
    }

    private static function message(Crawler $page): string
    {
        return $page->filter('[data-test="subscribed"] [data-slot="alert-description"]')->text();
    }
}
