<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\LanguageModel\LanguageModels;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * "AI suggestions" of the screen "Edit", from the first entry in the field to the answer of the model or its failure.
 */
final class SuggestedCategoriesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use FilesAFeedAsBob;
    use GetsServices;

    public function testTheSuggestionsServe30DaysWithoutAnotherSearch(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-12-22 09:00:00'));
        self::follow(self::FEED, []);
        self::follow('https://a.fake.test/feed.xml', ['sport', 'Rugby', 'Weather', 'Travel']);
        $this->signIn();
        FakeLanguageModels::answer(LanguageModels::MODEL, [
            'existing' => ['Sport', 'Rugby', 'Weather', 'Travel'],
            'new' => ['Football'],
        ]);

        $edit = $this->client->request('GET', '/feeds/' . self::key(self::FEED) . '/edit');
        static::assertSame([], FakeLanguageModels::requests());
        static::assertStringStartsWith(
            'Entering this field sends Google the title',
            $edit->filter('[data-test="categories-suggestions"]')->text(),
        );
        $waiting = $edit->filter('[data-test="category-list"] [data-test="category-suggestions"]');
        static::assertSame('true', $waiting->attr('data-due'));
        static::assertCount(1, $waiting->filter('[data-test="category-suggestions-searching"]'));

        $found = $this->component()->call('search')->render()->crawler();
        static::assertSame(['sport', 'Rugby', 'Weather'], self::suggestions($found));
        static::assertSame('3 AI suggestions', self::announced($found));
        static::assertSame('false', $found->filter('[data-test="category-suggestions"]')->attr('data-due'));

        $clock->sleep((30 * 86_400) - 1);
        $edit = $this->client->request('GET', '/feeds/' . self::key(self::FEED) . '/edit');
        static::assertSame(['sport', 'Rugby', 'Weather'], self::suggestions($edit));
        $this->component()->call('search');
        static::assertCount(1, FakeLanguageModels::requests());

        $clock->sleep(1);
        static::assertCount(
            1,
            $this->component()->render()->crawler()->filter('[data-test="category-suggestions-searching"]'),
        );
        $this->component()->call('search');
        static::assertCount(2, FakeLanguageModels::requests());
    }

    public function testNewNamesSayThatTheyAreNew(): void
    {
        self::follow(self::FEED, ['Sport']);
        $this->signIn();
        FakeLanguageModels::answer(LanguageModels::MODEL, ['existing' => [], 'new' => ['Football', 'aggregator']]);

        $found = $this->component()->call('search')->render()->crawler();

        static::assertSame(['Football New'], self::suggestions($found));
        static::assertSame('1 AI suggestion', self::announced($found));
    }

    public function testASearchUnderWayIsNotStartedTwiceAndFailsAfterItsDelay(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-12-22 09:00:00'));
        self::follow(self::FEED, []);
        $this->signIn();
        self::service(Connection::class)
            ->executeStatement("UPDATE account_feed SET category_search_at = '2026-12-22 08:59:50'");

        $component = $this->component()->call('search');
        $waiting = $component->render()->crawler()->filter('[data-test="category-suggestions"]');
        static::assertSame('Searching for suggestions…', self::announced($waiting));
        static::assertCount(1, $waiting->filter('[data-test="category-suggestions-searching"]'));
        static::assertSame('delay(19000)|$render', $waiting->attr('data-poll'));
        static::assertStringContainsString('account-listener', (string) $waiting->attr('data-controller'));

        $clock->sleep(18);
        $failed = $component->refresh()->render()->crawler();
        static::assertSame(
            'Suggestions unavailable for now',
            $failed->filter('[data-test="category-suggestions-message"]')->text(),
        );
        static::assertNull($failed->filter('[data-test="category-suggestions"]')->attr('data-poll'));

        // The same display never asks again: the next opening of the screen does.
        $component->call('search');
        static::assertSame([], FakeLanguageModels::requests());
        $this->component()->call('search');
        static::assertCount(1, FakeLanguageModels::requests());
    }

    public function testAModelThatRefusesAndOneThatFindsNothingSaySo(): void
    {
        self::follow(self::FEED, []);
        $this->signIn();
        FakeAtProtoNetwork::refuseRequestsTo('generativelanguage.googleapis.com', 503, 'UNAVAILABLE');
        static::assertSame(
            'Suggestions unavailable for now',
            self::announced($this->component()->call('search')->render()->crawler()),
        );

        FakeAtProtoNetwork::reset();
        FakeLanguageModels::answer(LanguageModels::MODEL, ['existing' => [], 'new' => []]);
        $none = $this->component()->call('search')->render()->crawler();
        static::assertSame(
            'No suggestion for this feed',
            $none->filter('[data-test="category-suggestions-message"]')->text(),
        );
    }

    /**
     * @return list<string>
     */
    private static function suggestions(Crawler $page): array
    {
        return $page->filter('[data-test="category-suggested"]')->each(static fn($option): string => $option->text());
    }

    private static function announced(Crawler $page): ?string
    {
        return $page->filter('[data-test="category-suggestions"]')->attr('data-status');
    }
}
