<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Repository\AccountFeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The private subscriptions that RssBase keeps belong to the user: they export as OPML, and an absence keeps them.
 */
final class KeptSubscriptionsTest extends WebTestCase
{
    use GetsServices;
    use KeepsAPrivateSubscriptionInRssBase;
    use ResetsRateLimiters;
    use ResetsTheReading;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::FEED, title: 'Letters', site: 'https://letters.fake.test/');
    }

    public function testTheKeptSubscriptionsExportAsOpml(): void
    {
        $this->keepOneInRssBase();
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->clickLink('Export them as OPML');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', expectedValue: 'text/x-opml; charset=UTF-8');
        static::assertStringContainsString(
            'no-store',
            (string) $this->client->getResponse()->headers->get('cache-control'),
        );
        $opml = new \Dom\XPath(\Dom\XMLDocument::createFromString((string) $this->client->getResponse()->getContent()));
        static::assertSame(self::FEED, $opml->evaluate('string(/opml/body/outline/@xmlUrl)'));
        static::assertSame('Letters', $opml->evaluate('string(/opml/body/outline/@title)'));
    }

    public function testNothingToExportIsNotOffered(): void
    {
        $this->signIn();
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="export"]');

        $this->client->request('GET', uri: '/subscriptions/kept.opml');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAbsenceDoesNotDeleteTheKeptSubscriptions(): void
    {
        $this->keepOneInRssBase();

        self::service(AccountFeedRepository::class)->removeAbsentSince(new \DateTimeImmutable('+31 days'));

        static::assertCount(1, self::kept());
    }
}
