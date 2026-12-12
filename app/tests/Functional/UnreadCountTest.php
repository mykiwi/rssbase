<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Twig\Components\UnreadCount;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The number of unread articles, next to "Articles" in the header and for each feed on "Subscriptions".
 */
final class UnreadCountTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    /** @var list<Uuid> */
    private array $articles = [];

    public function testTheHeaderAndTheSubscriptionsCountTheUnreadArticlesAndShowNothingAtZero(): void
    {
        $this->followThreeArticles();

        self::assertSelectorTextSame('[data-test="to-articles"] [data-test="unread-count"] [aria-hidden]', text: '3');
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorTextSame('[data-test="feed-unread"] [aria-hidden]', text: '3');
        self::assertSelectorTextSame('[data-test="feed-unread"] .sr-only', text: '3 unread articles');

        foreach ($this->articles as $article) {
            $this->client->request('GET', uri: \sprintf('/articles/%s', $article->toRfc4122()));
        }

        self::assertSelectorTextSame('[data-test="unread-count"]', text: '');
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="feed-unread"]');
    }

    public function testAThousandUnreadArticlesShowAs999Plus(): void
    {
        $this->followThreeArticles();
        $connection = self::service(Connection::class);
        $connection->executeStatement(<<<'SQL'
            WITH RECURSIVE n (i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 1000)
            INSERT INTO article (article_id, feed_id, identity, title, published_at, first_seen_at)
            SELECT randomblob(16), feed_id, randomblob(32), 'Many', '2026-11-01 00:00:00', '2026-11-01 00:00:00'
            FROM n, feed
            SQL);
        // Without an address, the key of an article is its id.
        $connection->executeStatement("UPDATE article SET address_key = article_id WHERE title = 'Many'");
        $connection->executeStatement(<<<'SQL'
            INSERT INTO account_article (account_id, address_key, article_id, feed_id, published_at, arrival, unread)
            SELECT account.account_id, article.address_key, article.article_id, article.feed_id, article.published_at,
                article.rowid, 1
            FROM account, article WHERE account.did = ? AND article.title = 'Many'
            SQL, [FakeAtProtoNetwork::ALICE_DID]);

        $this->client->request('GET', uri: '/feeds');

        self::assertSelectorTextSame('[data-test="unread-count"] [aria-hidden]', text: '999+');
        self::assertSelectorTextSame('[data-test="unread-count"] .sr-only', text: 'More than 999 unread articles');
    }

    public function testMarkingAPageTellsTheCountToRenderAgain(): void
    {
        $this->followThreeArticles();
        $list = $this->createLiveComponent('ArticleList', [], $this->client);
        $ids = (string) $list->render()->crawler()->filter('[data-test="mark-page"]')->attr('data-live-ids-param');

        $list->call('markPage', ['ids' => $ids]);

        $this->assertComponentEmitEvent($list, UnreadCount::CHANGED);
        static::assertSame(
            '',
            trim(
                $this
                    ->createLiveComponent('UnreadCount', [], $this->client)
                    ->emit(UnreadCount::CHANGED)
                    ->render()
                    ->crawler()
                    ->text(),
            ),
        );
    }

    private function followThreeArticles(): void
    {
        self::follow(self::BLOG, title: 'The Blog');
        FakeAtProtoNetwork::makeUnreachable('blog.fake.test');
        $this->articles = self::addArticles(self::BLOG, count: 3, from: '2026-11-24 10:00:00');
        $this->signInAndFollow();
    }
}
