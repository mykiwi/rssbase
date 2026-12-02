<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The articles of a feed followed in private reach "Articles" and the page of the feed of its account, and of no other.
 */
final class PrivateArticlesTest extends WebTestCase
{
    use SignsInToRead;

    private const string LETTERS = 'https://letters.fake.test/feed.xml?token=s3cr3t';

    public function testTheArticlesOfAPrivateFeedAreReadByItsAccountOnly(): void
    {
        $key = self::feedAddress(self::LETTERS)->recordKey();
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
            'feedUrl' => self::LETTERS,
            'title' => 'Letters',
            'createdAt' => '2026-11-24T10:00:00.000Z',
        ]);
        FakeWeb::feed(self::LETTERS, title: 'Letters', items: []);
        self::addArticles(self::LETTERS, count: 1, from: '2026-11-24 10:00:00', prefix: 'Letter');

        $this->signInAndFollow();
        self::assertSelectorTextContains('[data-test="article-title"]', text: 'Letter');
        $this->client->request('GET', uri: '/feeds/' . $key);
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        $this->client->followRedirects(false);
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::BOB),
            FakeAtProtoNetwork::BOB_DID,
        );
        $this->client->request('GET', uri: '/feeds');
        self::assertSelectorNotExists('[data-test="article"]');
        $this->client->request('GET', uri: '/feeds/' . $key);
        self::assertResponseStatusCodeSame(404);
    }
}
