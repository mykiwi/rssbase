<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\LanguageModel\LanguageModels;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountFeedSuggestions;
use App\Repository\AccountRepository;
use App\Subscription\Categories;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\Suggestion\SuggestCategories;
use App\Subscription\Suggestion\SuggestCategoriesHandler;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Alice follows a feed in private, under a title of her own, next to public and private subscriptions with their
 * categories: the worker searches the categories of that feed.
 *
 * @require-extends KernelTestCase
 */
trait SearchesCategories
{
    use AddsArticles;
    use ClockSensitiveTrait;
    use GetsServices;
    use ResetsRateLimiters;
    use ResetsTheReading;

    private const string FEED = 'https://letters.fake.test/feed.xml';

    private Did $alice;
    private ClockInterface $clock;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        FakeHub::reset();
        FakeSentryTransport::reset();
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-12-22 09:00:00'));
        self::resetRateLimiters();
        self::resetTheReading();
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)
            ->recordLogin($this->alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        self::service(AccountFeedRepository::class)
            ->follow(
                $this->alice,
                [
                    self::subscription(self::FEED, ['Mine'], Place::Local, customTitle: 'Letters of my ex'),
                    self::subscription('https://a.fake.test/feed.xml', ['École', 'Sport'], Place::Repository),
                    self::subscription('https://b.fake.test/feed.xml', ['Sport'], Place::Repository),
                    self::subscription('https://c.fake.test/feed.xml', ['Illness', 'SPORT'], Place::Local),
                    self::subscription('https://d.fake.test/feed.xml', ['Therapy'], Place::Space),
                ],
                Place::cases(),
                $this->clock->now(),
            );
        self::addArticles(self::FEED, count: 22, from: '2026-12-20 08:00', prefix: 'Post');
        self::service(Connection::class)
            ->executeStatement("UPDATE feed SET title = 'Letters', site_url = 'https://letters.fake.test/home?token=s3cr3t' WHERE url = ?", [
                self::FEED,
            ]);
    }

    /**
     * @param array<string, mixed>|string $answer
     */
    private function suggest(array|string $answer, ?\DateTimeImmutable $askedAt = null): void
    {
        FakeLanguageModels::answer(LanguageModels::MODEL, $answer);
        self::service(SuggestCategoriesHandler::class)(
            new SuggestCategories($this->alice, self::key(), 'en', $askedAt ?? $this->clock->now()),
        );
    }

    /**
     * @return ?list<string>
     */
    private function kept(): ?array
    {
        return self::service(AccountFeedSuggestions::class)
            ->state($this->alice, self::key())
            ?->names($this->clock->now());
    }

    /**
     * @param list<string> $categories
     */
    private static function subscription(
        string $feed,
        array $categories,
        Place $place,
        ?string $customTitle = null,
    ): Subscription {
        $address = self::feedAddress($feed);

        return new Subscription(
            $address,
            'Title',
            null,
            new \DateTimeImmutable('2026-11-20 10:00:00'),
            Copies::one($place, $address->recordKey()),
            $customTitle,
            Categories::of($categories),
        );
    }

    private static function key(): string
    {
        return self::feedAddress(self::FEED)->recordKey();
    }
}
