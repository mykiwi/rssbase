<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Once an import ends, its page proposes the folders of the file as categories of the feeds that the account follows.
 */
final class ImportFoldersTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use WritesTheImport;

    private const string A = 'https://a.fake.test/feed.xml';
    private const string B = 'https://b.fake.test/feed.xml';
    private const string C = 'https://c.fake.test/feed.xml';
    private const string D = 'https://d.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        foreach ([self::A, self::C, self::D] as $feed) {
            FakeWeb::rssFeed($feed, title: (string) parse_url($feed, \PHP_URL_HOST));
        }

        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION, self::key(self::B), [
            'feedUrl' => self::B,
            'tags' => ['Mine'],
            'createdAt' => '2026-11-20T10:00:00.000Z',
        ]);
    }

    public function testTheFoldersOfTheFileBecomeTheCheckedCategoriesOfTheFollowedFeeds(): void
    {
        $proposal = $this->importAndOpenTheProposal();

        static::assertSame(
            [
                'Sport 2 feeds · anyone can read it: 2 public feeds',
                'Tech 1 feed · anyone can read it: 1 public feed',
                'Perso 1 feed · private',
            ],
            $proposal
                ->filter('[data-test="import-folder"]')
                ->each(
                    static fn(Crawler $folder): string => (
                        preg_replace('/\s+/', replacement: ' ', subject: trim($folder->text())) ?? ''
                    ),
                ),
        );

        $form = $proposal->filter('[data-test="import-folders"]')->form();
        $perso = $form->get('folders[2]');
        static::assertInstanceOf(ChoiceFormField::class, $perso);
        $perso->untick();
        $this->client->submit($form);

        static::assertResponseRedirects('/subscriptions');
        $public = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION);
        static::assertSame(['Sport', 'Tech'], $public[self::key(self::A)]['tags'] ?? null);
        static::assertSame(['Mine', 'Sport'], $public[self::key(self::B)]['tags'] ?? null);
        static::assertArrayNotHasKey(self::key(self::C), $public);
        static::assertArrayNotHasKey(
            'tags',
            FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key(self::D)] ?? [],
        );
        $this->client->request('GET', '/subscriptions/import');
        static::assertResponseRedirects('/subscriptions');
    }

    public function testAFailedWriteShowsTheFoldersAsTheUserLeftThem(): void
    {
        $proposal = $this->importAndOpenTheProposal();
        $form = $proposal->filter('[data-test="import-folders"]')->form();
        $perso = $form->get('folders[2]');
        static::assertInstanceOf(ChoiceFormField::class, $perso);
        $perso->untick();
        // The import wrote its public feeds in one call: the categories go in the second one.
        FakeRepository::failWrite(2);

        $again = $this->client->submit($form);

        static::assertResponseStatusCodeSame(422);
        static::assertSame(
            [true, true, false],
            $again
                ->filter('[data-test="import-folder"] input')
                ->each(static fn(Crawler $box): bool => null !== $box->attr('checked')),
        );
    }

    public function testAFeedWhoseAddressChangesAtTheImportKeepsItsFolder(): void
    {
        FakeWeb::redirect('https://moved.fake.test/old.xml', to: self::C);
        $this->signIn();
        $this->importOpml(
            '<outline text="Moved"><outline text="M" xmlUrl="https://moved.fake.test/old.xml"/></outline>',
        );
        $this->startImport();
        $this->write();

        $proposal = $this->client->request('GET', '/subscriptions/import');
        static::assertStringContainsString('1 feed', $proposal->filter('[data-test="import-folder"]')->text());
        $this->client->submit($proposal->filter('[data-test="import-folders"]')->form());

        static::assertSame(
            ['Moved'],
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key(self::C)]['tags']
            ?? null,
        );
    }

    public function testAFileOfFeedsFollowedAlreadyProposesItsFolders(): void
    {
        $this->signIn();

        $this->importOpml('<outline text="Sport"><outline text="B" xmlUrl="' . self::B . '"/></outline>');

        static::assertSame(
            ['Sport 1 feed · anyone can read it: 1 public feed'],
            $this->client
                ->getCrawler()
                ->filter('[data-test="import-folder"]')
                ->each(
                    static fn(Crawler $folder): string => (
                        preg_replace('/\s+/', replacement: ' ', subject: trim($folder->text())) ?? ''
                    ),
                ),
        );
    }

    public function testDecliningForgetsTheFoldersAndWritesNothing(): void
    {
        $proposal = $this->importAndOpenTheProposal();

        $this->client->submit($proposal->selectButton('Do not add')->form());

        static::assertResponseRedirects('/subscriptions');
        static::assertArrayNotHasKey(
            'tags',
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION)[self::key(self::A)] ?? [],
        );
        $this->client->request('GET', '/subscriptions/import');
        static::assertResponseRedirects('/subscriptions');
    }

    /**
     * Imports a file whose "Sport" lists A and B, which the account follows already, "Tech" lists A again and C, ignored,
     * and "Perso" lists D, followed in private.
     */
    private function importAndOpenTheProposal(): Crawler
    {
        $this->signIn();
        $this->importOpml(
            '<outline text="Sport"><outline text="A" xmlUrl="'
            . self::A
            . '"/><outline text="B" xmlUrl="'
            . self::B
            . '"/></outline>'
            . '<outline text="Tech"><outline text="A again" xmlUrl="'
            . self::A
            . '"/><outline text="C" xmlUrl="'
            . self::C
            . '"/></outline>'
            . '<outline text="Perso"><outline text="D" xmlUrl="'
            . self::D
            . '"/></outline>',
        );
        $this->startImport([self::C => 'ignore', self::D => 'private']);
        $summary = $this->write();

        static::assertSame(
            '/subscriptions/import',
            $summary->filter('[data-test="import-summary-folders"]')->attr('href'),
        );
        // The message goes, the way to the proposal stays.
        static::assertSame(
            '/subscriptions/import',
            $this->client
                ->request('GET', '/subscriptions')
                ->filter('[data-test="import-folders-pending"]')
                ->attr('href'),
        );

        return $this->client->request('GET', '/subscriptions/import');
    }
}
