<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\ReadState;
use App\AtProto\Identity\Did;
use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * "History" lists the articles that the account read, the last read first, and each one can become unread again.
 */
final class HistoryTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    /** @var list<Uuid> Article 0, Article 1 and Article 2 of the blog */
    private array $articles = [];

    private ClockInterface $clock;

    public function testTheHistoryListsTheReadArticlesTheLastReadFirst(): void
    {
        $this->readTwoOfThree();

        $this->client->request('GET', uri: '/history');

        self::assertSelectorTextSame('h1', text: 'History');
        static::assertSame(['Article 2', 'Article 0'], $this->titles());
    }

    public function testTheArticlesReadAtOnceKeepTheOrderOfTheirDatesAcrossPagesOf50(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $articles = self::addArticles(self::BLOG, count: 60, from: '2026-11-01 00:00:00');
        $this->signInAndFollow();
        self::service(ReadState::class)->markRead(Did::fromString(FakeAtProtoNetwork::ALICE_DID), $articles);

        $this->client->request('GET', uri: '/history');

        $first = $this->titles();
        static::assertCount(50, $first);
        static::assertSame(['Article 59', 'Article 10'], [$first[0], $first[49]]);
        self::assertSelectorNotExists('[data-test="newer"]');

        $this->client->clickLink('Read before');

        static::assertSame('Article 9', $this->titles()[0]);
        static::assertCount(10, $this->titles());
        self::assertSelectorNotExists('[data-test="older"]');

        $this->client->clickLink('Read after');

        static::assertSame($first, $this->titles());
    }

    public function testAnArticleMarkedAsUnreadLeavesTheHistoryAndComesBackInArticles(): void
    {
        $this->readTwoOfThree();

        $render = $this
            ->createLiveComponent('HistoryList', [], $this->client)
            ->call('markUnread', ['id' => $this->articles[2]->toRfc4122()])
            ->render()
            ->crawler();

        static::assertSame(
            ['Article 0'],
            $render->filter('[data-test="article-title"]')->each(static fn($title): string => $title->text()),
        );
        $this->client->request('GET', uri: '/feeds');
        static::assertSame(['Article 2', 'Article 1'], $this->titles());
    }

    public function testThePageOfAnArticleMarksItAsUnread(): void
    {
        $this->readTwoOfThree();

        $render = $this
            ->createLiveComponent('MarkUnread', ['article' => $this->articles[0]->toRfc4122()], $this->client)
            ->call('markUnread')
            ->render()
            ->crawler();

        static::assertSame('Marked as unread.', $render->filter('[data-test="marked-unread"]')->text());
        $this->client->request('GET', uri: '/history');
        static::assertSame(['Article 2'], $this->titles());
    }

    public function testPreviousAndNextFollowTheOrderOfReadingFromTheHistory(): void
    {
        $this->readTwoOfThree();
        $this->client->request('GET', uri: '/history');

        $this->client->clickLink('Article 0');

        self::assertSelectorTextSame('[data-test="back-to-list"]', text: '← History');
        static::assertStringContainsString('Article 2', $this->attributeOf(
            '[data-test="previous"]',
            attribute: 'aria-label',
        ));
        self::assertSelectorNotExists('[data-test="next"]');
    }

    public function testTheHistoryShowsTheFollowedFeedsOnlyAndAResubscriptionBringsItsArticlesBack(): void
    {
        $this->readTwoOfThree();
        $record = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);

        FakeRepository::reset();
        $this->client->request('GET', uri: '/history');

        self::assertSelectorTextSame('[data-test="history-empty"] h2', text: 'No article read yet');

        foreach ($record as $key => $value) {
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, $key, $value);
        }

        $this->client->request('GET', uri: '/history');
        static::assertSame(['Article 2', 'Article 0'], $this->titles());
    }

    public function testEverythingReadLeadsToTheHistory(): void
    {
        $this->readTwoOfThree();
        $this->client->request('GET', uri: \sprintf('/articles/%s', $this->articles[1]->toRfc4122()));
        $this->client->request('GET', uri: '/feeds');

        $this->client->clickLink('See the history');

        self::assertRouteSame('history');
        static::assertSame(['Article 1', 'Article 2', 'Article 0'], $this->titles());
    }

    /**
     * Alice opens Article 0, then Article 2 a minute later.
     */
    private function readTwoOfThree(): void
    {
        $this->clock = self::mockTime(new \DateTimeImmutable('2026-12-03 10:00:00'));
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->articles = self::addArticles(self::BLOG, count: 3, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();

        foreach ([0, 2] as $article) {
            $this->client->request('GET', uri: \sprintf('/articles/%s', $this->articles[$article]->toRfc4122()));
            $this->clock->sleep(60);
        }
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        return $this->client
            ->getCrawler()
            ->filter('[data-test="article-title"]')
            ->each(static fn($title): string => $title->text());
    }

    private function attributeOf(string $selector, string $attribute): string
    {
        return (string) $this->client->getCrawler()->filter($selector)->attr($attribute);
    }
}
