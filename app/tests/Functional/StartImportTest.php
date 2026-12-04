<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The validation of the review: nothing reaches the account before the feeds are opened, and a private feed needs the
 * library first.
 */
final class StartImportTest extends WebTestCase
{
    use ImportsAFile;
    use ResetsRateLimiters;
    use ResetsTheReading;

    private const string REPOSITORY_ONLY = 'atproto repo:io.rssbase.feed.subscription';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAValidatedImportWritesNothingBeforeItsFeedsAreOpened(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');

        $this->startImport(['https://old.fake.test/feed.xml' => 'ignore']);
        $this->client->followRedirect();

        self::assertRouteSame('subscriptions_import');
        self::assertSelectorTextSame('h1', text: 'Import in progress');
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorTextSame('[data-test="import-running"]', text: 'Import in progress');
        self::assertSelectorNotExists('[data-test="import"]');
    }

    public function testAFileSentDuringAnImportLeadsToIt(): void
    {
        $this->signIn();
        $this->importFixture('miniflux.opml');
        $this->startImport();

        $this->client->request('POST', uri: '/subscriptions/import', parameters: [
            '_csrf_token' => $this->csrfToken(),
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextSame('h1', text: 'Import in progress');
    }

    public function testAPrivateFeedWithoutTheAccessAsksForTheApprovalAndComesBackWithTheChoices(): void
    {
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();
        $this->importFixture('miniflux.opml');

        $this->startImport(['https://blog-a.fake.test/feed.xml' => 'private']);
        FakeAuthorizationServer::store()->grantedScope = null;
        self::answer(
            $this->client,
            (string) $this->client->getResponse()->headers->get('Location'),
            FakeAtProtoNetwork::ALICE_DID,
        );

        self::assertRouteSame('subscriptions_import');
        self::assertSelectorNotExists('[data-test="import-review-error"]');
        static::assertCount(1, $this->client->getCrawler()->filter('[data-test="import-choice-private"]:checked'));
        static::assertSame([], FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testARefusalComesBackWithTheChoicesAndSaysWhy(): void
    {
        FakeAuthorizationServer::grantOnly(self::REPOSITORY_ONLY);
        $this->signIn();
        $this->importFixture('miniflux.opml');

        $this->startImport(['https://blog-a.fake.test/feed.xml' => 'private']);
        self::answer(
            $this->client,
            (string) $this->client->getResponse()->headers->get('Location'),
            FakeAtProtoNetwork::ALICE_DID,
        );

        self::assertRouteSame('subscriptions_import');
        self::assertSelectorTextContains('[data-test="import-review-error"]', text: 'approve RssBase again');
        static::assertCount(1, $this->client->getCrawler()->filter('[data-test="import-choice-private"]:checked'));
        static::assertSame([], FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION));
    }

    public function testAnAccountWithoutTheWriteCannotImport(): void
    {
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.other');
        $this->signIn();

        $this->client->request('GET', uri: '/subscriptions');
        self::assertSelectorNotExists('[data-test="import"]');

        $this->client->request('POST', uri: '/subscriptions/import', parameters: [
            '_csrf_token' => $this->csrfToken(),
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    private function csrfToken(): string
    {
        return (string) $this->client
            ->request('GET', uri: '/subscriptions')
            ->filter('input[name="_csrf_token"]')
            ->attr('value');
    }
}
