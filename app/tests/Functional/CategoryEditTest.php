<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The screen of a category: "Rename" and "Delete" for all its feeds.
 */
final class CategoryEditTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use SubscribesThroughTheForm;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key('a'), self::value('a'));
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key('b'), self::value('b'));
        $this->signIn();
    }

    public function testTheScreenOpensFromTheListOfTheCategoryAndRenamesItForAllItsFeeds(): void
    {
        $list = $this->client->request('GET', '/categories/sprot');
        static::assertSame('/categories/Sprot/edit', $list->filter('[data-test="edit-feed-link"]')->attr('href'));
        $edit = $this->client->request('GET', '/categories/Sprot/edit');
        static::assertStringContainsString('2 feeds', $edit->filter('main')->text());
        static::assertStringContainsString('anyone can read the new name', $edit->filter('main')->text());

        $this->client->submitForm('Rename', ['to' => '  ']);
        static::assertResponseStatusCodeSame(422);
        $this->client->submitForm('Rename', ['to' => 'Sport']);

        static::assertResponseRedirects('/categories/Sport');
        static::assertSame(
            ['Sport'],
            self::tagsOf(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame(
            ['Sport'],
            self::tagsOf(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testARenameThatSomeFeedsDidNotTakeKeepsTheNewNameToTryAgain(): void
    {
        $this->client->request('GET', '/categories/Sprot/edit');
        FakeRepository::failWrite(1);

        $this->client->submitForm('Rename', ['to' => 'Sport']);

        static::assertResponseStatusCodeSame(422);
        static::assertSame('Sport', $this->client->getCrawler()->filter('[data-test="category-to"]')->attr('value'));
        $this->client->submitForm('Rename');
        static::assertResponseRedirects('/categories/Sport');
        static::assertSame(
            ['Sport'],
            self::tagsOf(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
    }

    public function testDeletingTheCategoryKeepsItsFeedsFollowed(): void
    {
        $this->client->request('GET', '/categories/Sprot/edit');

        $this->client->submitForm('Delete');

        static::assertResponseRedirects('/feeds');
        static::assertSame(
            [self::key('a')],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame(
            [],
            self::tagsOf(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        $this->client->request('GET', '/categories/Sprot/edit');
        static::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, array<array-key, mixed>> $records
     *
     * @return list<mixed> the categories of the records, all together
     */
    private static function tagsOf(array $records): array
    {
        return array_values(array_merge(...array_values(array_map(static fn(array $record): array => (
            \is_array($record['tags'] ?? null) ? $record['tags'] : []
        ), $records))));
    }

    private static function key(string $name): string
    {
        return (FeedAddress::tryFrom(
            "https://feeds.fake.test/{$name}.xml",
        ) ?? throw new \LogicException())->recordKey();
    }

    /**
     * @return array<string, mixed>
     */
    private static function value(string $name): array
    {
        return [
            'feedUrl' => "https://feeds.fake.test/{$name}.xml",
            'tags' => ['Sprot'],
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ];
    }
}
