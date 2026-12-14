<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\GetsServices;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The address of another feed that the account follows, on the screen "Edit": the form proposes the subscription that
 * remains, and "Save" merges the two into it, with the articles of the old feed.
 */
final class MergeSubscriptionsTest extends WebTestCase
{
    use GetsServices;
    use InteractsWithLiveComponents;
    use SignsInToRead;

    private const array BLOG_RECORD = [
        'feedUrl' => self::BLOG,
        'customTitle' => 'My blog',
        'tags' => ['Tech'],
        'createdAt' => '2026-11-20T10:00:00.000Z',
    ];

    private const array NEWS_RECORD = [
        'feedUrl' => self::NEWS,
        'title' => 'News',
        'tags' => ['News'],
        'createdAt' => '2026-11-24T10:00:00.000Z',
    ];

    public function testTheProposalWritesNothingThenSaveMergesTheSubscriptionsWithTheStateOfTheOldArticles(): void
    {
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::BLOG),
            self::BLOG_RECORD,
        );
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::NEWS),
            self::NEWS_RECORD,
        );
        self::publish();
        $this->signInAndFollow();
        $this->client->request('GET', '/articles/' . self::idOf('Read post'));
        foreach (['Starred post' => 'favorites', 'Later post' => 'later'] as $title => $shelf) {
            $this->createLiveComponent('ArticleList', [], $this->client)->call('shelve', [
                'id' => self::idOf($title),
                'shelf' => $shelf,
            ]);
        }
        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);

        $proposal = $this->save(['address' => self::NEWS, 'title' => 'My blog', 'categories' => ['Tech']]);

        static::assertResponseIsSuccessful();
        static::assertStringContainsString(
            'merges this subscription and "News" into one at this address, followed since November 20, 2026',
            $proposal->filter('[data-test="edit-merge"]')->text(),
        );
        static::assertSame(
            ['Tech', 'News'],
            $proposal
                ->filter('[data-categories-field-target="list"] input[type="checkbox"][checked]')
                ->each(static fn(Crawler $box): string => (string) $box->attr('value')),
        );
        static::assertCount(1, $proposal->filter('[data-test="edit-public"][checked]'));
        static::assertSame($records, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        // Another address that does not answer: the error does not name the feed of the proposal any more.
        $this->save([
            'address' => 'https://gone.fake.test/feed.xml',
            'title' => 'My blog',
            'categories' => ['Tech'],
            'merge' => self::key(self::NEWS),
        ]);
        static::assertResponseStatusCodeSame(422);
        self::assertSelectorNotExists('[data-test="edit-merge"]');
        self::assertSelectorNotExists('[name="merge"]');

        // A merge that does not name the feed of the address, as after a change of the address, proposes again.
        $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech'],
            'merge' => '1',
        ]);
        static::assertResponseIsSuccessful();
        static::assertSame($records, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech', 'News'],
            'merge' => self::key(self::NEWS),
        ]);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEWS));
        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame([self::key(self::NEWS)], array_keys($records));
        static::assertSame(['My blog', ['News', 'Tech'], '2026-11-20T10:00:00.000Z'], [
            $records[self::key(self::NEWS)]['customTitle'] ?? null,
            $records[self::key(self::NEWS)]['tags'] ?? null,
            $records[self::key(self::NEWS)]['createdAt'] ?? null,
        ]);
        static::assertSame(
            [
                'News item' => 'unread',
                'Unread post' => 'unread',
                'Later post' => 'unread',
                'Starred post' => 'unread',
                'Read post' => 'read',
            ],
            self::states($this->client->request('GET', '/feeds/' . self::key(self::NEWS))),
        );
        static::assertSame(['Starred post'], self::titles($this->client->request('GET', '/favorites')));
        static::assertSame(['Later post'], self::titles($this->client->request('GET', '/later')));
        static::assertSame(['Read post'], self::titles($this->client->request('GET', '/history')));
    }

    public function testAMergeWithAPrivateSubscriptionProposesPrivateAndPublishingAsksForTheConfirmation(): void
    {
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::BLOG),
            self::BLOG_RECORD,
        );
        FakeSpaces::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::NEWS),
            self::NEWS_RECORD,
        );
        self::publish();
        $this->signInAndFollow();

        $proposal = $this->save(['address' => self::NEWS, 'title' => 'My blog', 'categories' => ['Tech']]);
        static::assertCount(1, $proposal->filter('[data-test="edit-private"][checked]'));

        $confirm = $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech', 'News'],
            'merge' => self::key(self::NEWS),
        ]);
        static::assertSame(self::NEWS, $confirm->filter('[data-test="confirm-address"]')->text());
        static::assertSame(
            'Its title becomes public too: My blog',
            $confirm->filter('[data-test="confirm-title"]')->text(),
        );
        static::assertSame(
            'Its categories become public too: News, Tech',
            $confirm->filter('[data-test="confirm-categories"]')->text(),
        );
        static::assertCount(1, FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));

        $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech', 'News'],
            'merge' => self::key(self::NEWS),
            'confirmed' => '1',
        ]);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEWS));
        static::assertSame(
            [self::key(self::NEWS)],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)),
        );
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAMergeOfAPrivateSubscriptionIntoAPublicOneLeavesNoPublicRecord(): void
    {
        FakeSpaces::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::BLOG),
            self::BLOG_RECORD,
        );
        FakeRepository::put(
            FakeAtProtoNetwork::ALICE_DID,
            Subscription::COLLECTION,
            self::key(self::NEWS),
            self::NEWS_RECORD,
        );
        self::publish();
        $this->signInAndFollow();

        $proposal = $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech'],
            'visibility' => 'private',
        ]);
        static::assertCount(1, $proposal->filter('[data-test="edit-private"][checked]'));

        $this->save([
            'address' => self::NEWS,
            'title' => 'My blog',
            'categories' => ['Tech', 'News'],
            'visibility' => 'private',
            'merge' => self::key(self::NEWS),
        ]);

        static::assertResponseRedirects('/feeds/' . self::key(self::NEWS));
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        $library = FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame([self::key(self::NEWS)], array_keys($library));
        static::assertSame(['My blog', ['News', 'Tech']], [
            $library[self::key(self::NEWS)]['customTitle'] ?? null,
            $library[self::key(self::NEWS)]['tags'] ?? null,
        ]);
    }

    public function testAMergeOfMoreThanTenCategoriesAsksToRemoveSome(): void
    {
        $tags = array_map(static fn(int $number): string => "Topic {$number}", range(start: 1, end: 6));
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::BLOG), [
            ...self::BLOG_RECORD,
            'tags' => \array_slice($tags, offset: 0, length: 3),
        ]);
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::NEWS), [
            ...self::NEWS_RECORD,
            'tags' => ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'],
        ]);
        self::publish();
        $this->signInAndFollow();

        $proposal = $this->save(['address' => self::NEWS, 'categories' => $tags]);
        static::assertCount(
            14,
            $proposal->filter('[data-categories-field-target="list"] input[type="checkbox"][checked]'),
        );

        $this->save([
            'address' => self::NEWS,
            'categories' => [...$tags, 'A', 'B', 'C', 'D', 'E'],
            'merge' => self::key(self::NEWS),
        ]);

        static::assertResponseStatusCodeSame(422);
        static::assertSame(
            'A subscription has 10 categories at most.',
            $this->client->getCrawler()->filter('[data-test="edit-error"]')->text(),
        );
        static::assertCount(2, FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    /**
     * Sends the form of "Edit" of the blog with these fields.
     *
     * @param array<string, mixed> $fields
     */
    private function save(array $fields): Crawler
    {
        $this->client->followRedirects(false);
        $this->client->request('GET', '/feeds/' . self::key(self::BLOG) . '/edit');
        $token = $this->client->getCrawler()->filter('[data-test="edit"] [name="_csrf_token"]')->attr('value');

        return $this->client->request('POST', '/feeds/' . self::key(self::BLOG) . '/edit', [
            '_csrf_token' => $token,
            'title' => '',
            'categories' => [],
            'visibility' => 'public',
            ...$fields,
        ]);
    }

    private static function publish(): void
    {
        FakeWeb::feed(self::BLOG, title: 'Blog', items: [
            [
                'guid' => 'read',
                'title' => 'Read post',
                'link' => 'https://blog.fake.test/read',
                'pubDate' => 'Mon, 23 Nov 2026 09:00:00 GMT',
            ],
            [
                'guid' => 'starred',
                'title' => 'Starred post',
                'link' => 'https://blog.fake.test/starred',
                'pubDate' => 'Mon, 23 Nov 2026 10:00:00 GMT',
            ],
            [
                'guid' => 'later',
                'title' => 'Later post',
                'link' => 'https://blog.fake.test/later',
                'pubDate' => 'Mon, 23 Nov 2026 11:00:00 GMT',
            ],
            [
                'guid' => 'unread',
                'title' => 'Unread post',
                'link' => 'https://blog.fake.test/unread',
                'pubDate' => 'Mon, 23 Nov 2026 12:00:00 GMT',
            ],
        ]);
        FakeWeb::feed(self::NEWS, title: 'News', site: 'https://news.fake.test/', items: [
            [
                'guid' => 'news',
                'title' => 'News item',
                'link' => 'https://news.fake.test/item',
                'pubDate' => 'Tue, 24 Nov 2026 09:00:00 GMT',
            ],
        ]);
    }

    /**
     * @return array<string, ?string> the state of each line, by its title
     */
    private static function states(Crawler $page): array
    {
        return array_combine(
            $page->filter('[data-test="article"] [data-test="article-title"]')->each(
                static fn(Crawler $title): string => $title->text(),
            ),
            $page->filter('[data-test="article"]')->each(
                static fn(Crawler $line): ?string => $line->attr('data-state'),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private static function titles(Crawler $page): array
    {
        return $page->filter('[data-test="article-title"]')->each(static fn(Crawler $title): string => $title->text());
    }

    private static function key(string $feed): string
    {
        return self::feedAddress($feed)->recordKey();
    }

    private static function idOf(string $title): string
    {
        $id = self::service(Connection::class)->fetchOne('SELECT article_id FROM article WHERE title = ?', [$title]);

        return Uuid::fromBinary(\is_string($id) ? $id : throw new \LogicException("No article {$title}."))->toRfc4122();
    }
}
