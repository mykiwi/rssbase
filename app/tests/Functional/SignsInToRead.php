<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Alice follows feeds in her repository, then signs in and reads.
 *
 * @require-extends WebTestCase
 */
trait SignsInToRead
{
    use AddsArticles;
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    private const string BLOG = 'https://blog.fake.test/feed.xml';
    private const string NEWS = 'https://news.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    private function signInAndFollow(): void
    {
        $this->signIn();
        $this->client->followRedirects();
    }

    private static function follow(string $feed, ?string $title): void
    {
        $address = self::feedAddress($feed);
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            $address->recordKey(),
            array_filter([
                'feedUrl' => $address->value,
                'title' => $title,
                'createdAt' => '2026-11-24T10:00:00.000Z',
            ]),
        );
    }
}
