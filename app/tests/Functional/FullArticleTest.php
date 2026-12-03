<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

final class FullArticleTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private const string PAGE = 'https://blog.fake.test/posts/1';

    private string $article = '';

    public function testTheFullArticleReplacesTheSummaryOfTheFeedForEveryReader(): void
    {
        $this->readASummary();
        FakeAtProtoNetwork::publish(self::PAGE, body: self::page(), contentType: 'text/html');

        $render = $this->reader()->call('fetchFull')->render();

        static::assertStringContainsString(
            'The whole story',
            $render->crawler()->filter('[data-test="article-content"]')->text(),
        );
        static::assertCount(0, $render->crawler()->filter('[data-test="fetch-full"]'));
        // Another render, as another reader of the feed would see it: no new fetching.
        $again = $this->reader()->render();
        static::assertStringContainsString(
            'The whole story',
            $again->crawler()->filter('[data-test="article-content"]')->text(),
        );
        static::assertCount(1, array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::PAGE, strict: true));
        // The article is read now: the page of its feed still lists it.
        $this->client->request('GET', uri: '/feeds/' . self::feedAddress(self::BLOG)->recordKey());
        self::assertSelectorTextSame('[data-test="article-reading-time"]', text: '4 min read');
    }

    public function testAPageThatDoesNotAnswerOrHoldsNoTextLeavesTheSummaryAndTheButton(): void
    {
        $this->readASummary();
        FakeAtProtoNetwork::publish(
            self::PAGE,
            body: '<!doctype html><title>Nothing</title><nav>Menu</nav>',
            contentType: 'text/html',
        );

        $render = $this->reader()->call('fetchFull')->render();

        static::assertCount(1, $render->crawler()->filter('[data-test="full-failed"]'));
        static::assertCount(1, $render->crawler()->filter('[data-test="fetch-full"]'));
        static::assertSame('Only a summary.', $render->crawler()->filter('[data-test="article-content"]')->text());

        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $render = $this->reader()->call('fetchFull')->render();
        static::assertCount(1, $render->crawler()->filter('[data-test="full-failed"]'));
    }

    public function testAFetchingUnderWayShowsAndTimesOutAfterTwoMinutes(): void
    {
        $clock = self::mockTime(new \DateTimeImmutable('2026-11-25 12:00:00'));
        $this->readASummary();
        $connection = self::getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement(
            "UPDATE article SET full_state = 'requested', full_requested_at = '2026-11-25 11:59:30'",
        );

        $render = $this->reader()->render();
        static::assertSame(
            'Getting the full article from its site…',
            $render->crawler()->filter('[data-test="full-status"]')->text(),
        );
        static::assertCount(0, $render->crawler()->filter('[data-test="fetch-full"]'));

        $clock->sleep(91);
        $render = $this->reader()->render();
        static::assertCount(1, $render->crawler()->filter('[data-test="full-failed"]'));
        static::assertCount(1, $render->crawler()->filter('[data-test="fetch-full"]'));
    }

    public function testAnAccountThatAsksForTooManyFullArticlesWaits(): void
    {
        $this->readASummary();
        $limiter = self::getContainer()->get('limiter.full_articles');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create(FakeAtProtoNetwork::ALICE_DID)->consume(30);

        $render = $this->reader()->call('fetchFull')->render();

        static::assertStringContainsString(
            'Wait a minute',
            $render->crawler()->filter('[data-test="full-status"]')->text(),
        );
        static::assertSame([], array_keys(FakeAtProtoNetwork::requests(), 'GET ' . self::PAGE, strict: true));
    }

    private function readASummary(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [[
            'guid' => '1',
            'title' => 'A post',
            'link' => self::PAGE,
            'description' => 'Only a summary.',
        ]]);
        $this->signInAndFollow();
        $this->client->clickLink('A post');
        $props = $this->client->getCrawler()->filter('[data-test="article-reader"]')->attr('data-live-props-value');
        /** @var array<string, mixed> $props */
        $props = json_decode((string) $props, associative: true, flags: \JSON_THROW_ON_ERROR);
        $this->article = \is_string($props['article'] ?? null) ? $props['article'] : '';
    }

    private function reader(): TestLiveComponent
    {
        return $this->createLiveComponent('ArticleReader', ['article' => $this->article], $this->client);
    }

    /**
     * An article of 800 words, in the page of its site, with what surrounds it.
     */
    private static function page(): string
    {
        $paragraphs = str_repeat(
            '<p>' . str_repeat('The whole story goes on and on here. ', times: 10) . '</p>',
            times: 10,
        );

        return (
            '<!doctype html><html><head><title>A post</title></head><body><nav><a href="/">Home</a></nav>'
            . "<article><h1>A post</h1>{$paragraphs}</article><footer>Comments are closed.</footer></body></html>"
        );
    }
}
