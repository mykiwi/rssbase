<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Feed\FeedAddress;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The categories that the screen "Edit" offers under its field: those of the account, with the number of their feeds.
 */
final class CategoryListTest extends WebTestCase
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
    }

    public function testTheListCountsTheFeedsOfEachCategoryWhateverItsCase(): void
    {
        self::follow('a', ['École', 'sport', '2026'], createdAt: '2026-11-21T10:00:00.000Z');
        self::follow('b', ['Sport'], createdAt: '2026-11-22T10:00:00.000Z');
        $key = self::follow('c', [], createdAt: '2026-11-23T10:00:00.000Z');
        $this->signIn();

        $edit = $this->client->request('GET', "/feeds/{$key}/edit");

        static::assertSame(
            ['2026 1 feed', 'École 1 feed', 'sport 2 feeds'],
            $edit->filter('[data-test="category-list"] [data-test="category-option"]')->each(
                static fn($option): string => $option->text(),
            ),
        );
        // The list of the browser, for a page without JavaScript.
        static::assertSame('category-suggestions', $edit->filter('[data-test="edit-category-new"]')->attr('list'));
        static::assertSame(
            ['2026', 'École', 'sport'],
            $edit->filter('#category-suggestions option')->each(
                static fn($option): string => $option->attr('value') ?? '',
            ),
        );
    }

    /**
     * @param list<string> $categories
     *
     * @return string the key of the feed
     */
    private static function follow(string $name, array $categories, string $createdAt): string
    {
        $address = "https://{$name}.fake.test/feed.xml";
        $key = (FeedAddress::tryFrom($address) ?? throw new \LogicException())->recordKey();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, [
            'feedUrl' => $address,
            'title' => $name,
            'tags' => $categories,
            'createdAt' => $createdAt,
        ]);

        return $key;
    }
}
