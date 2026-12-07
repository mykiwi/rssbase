<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Repo;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\AtProto\Xrpc\AuthorizedXrpc;
use App\AtProto\Xrpc\PdsAccess;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeOutages;
use App\Tests\Fake\FakeRepository;
use App\Tests\Fake\FakeTokens;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class RepoClientWriteTest extends TestCase
{
    private const string COLLECTION = 'io.rssbase.feed.subscription';
    private const string APPLY_WRITES = 'POST ' . FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.repo.applyWrites';

    private MockHttpClient $http;
    private RepoClient $repo;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->http = new MockHttpClient(new FakeAtProtoNetwork());
        $this->repo = new RepoClient($this->http, new AuthorizedXrpc($this->http));
    }

    public function testAWriteAsksForTheNonceOfThePdsOnceThenKeepsIt(): void
    {
        $access = $this->signIn();

        $this->repo->applyWrites($access, [self::create('first')]);
        $this->repo->applyWrites($access, [self::create('second')]);

        static::assertSame(
            ['first', 'second'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
        );
        // The first write sends no nonce, and is sent again with the one the PDS gives. The second has it.
        static::assertCount(3, array_keys(FakeAtProtoNetwork::requests(), self::APPLY_WRITES, strict: true));
    }

    public function testAPdsMayAskForItsNonceWithoutABody(): void
    {
        FakeOutages::askForNoncesWithoutBody((string) parse_url(FakeAtProtoNetwork::PDS, \PHP_URL_HOST));
        $access = $this->signIn();

        $this->repo->applyWrites($access, [self::create('first')]);

        static::assertSame(
            ['first'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
        );
    }

    public function testTheWritesOfABatchApplyTogether(): void
    {
        $access = $this->signIn();
        foreach (['kept', 'changed'] as $key) {
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, $key, value: [
                'feedUrl' => 'https://a.test/',
            ]);
        }

        $this->repo->applyWrites($access, [
            self::create('new'),
            Write::update(self::COLLECTION, key: 'changed', value: ['feedUrl' => 'https://b.test/']),
            Write::delete(self::COLLECTION, key: 'kept'),
        ]);

        $records = FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION);
        static::assertSame(['changed', 'new'], array_keys($records));
        static::assertSame(
            ['$type' => self::COLLECTION, 'feedUrl' => 'https://example.com/new.xml'],
            $records['new'] ?? null,
        );
        static::assertSame(['$type' => self::COLLECTION, 'feedUrl' => 'https://b.test/'], $records['changed'] ?? null);
    }

    public function testABatchWithAFailingWriteLeavesTheRepositoryAsItWas(): void
    {
        $access = $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'taken', value: [
            'feedUrl' => 'https://a.test/',
        ]);

        try {
            $this->repo->applyWrites($access, [
                self::create('new'),
                self::create('taken'),
            ]);
            static::fail('The PDS applied a creation on an existing key.');
        } catch (ProviderUnreachable) {
            static::assertSame(
                ['taken'],
                array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
            );
        }
    }

    public function testAProviderThatDidNotGrantTheCollectionRefusesTheWrite(): void
    {
        FakeAuthorizationServer::grantOnly('atproto');
        $access = $this->signIn();

        $this->expectException(WriteRefused::class);

        $this->repo->applyWrites($access, [self::create('first')]);
    }

    public function testAnExpiredAccessTokenIsRefused(): void
    {
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $access = $this->signIn();

        $this->expectException(WriteRefused::class);

        $this->repo->applyWrites($access, [self::create('first')]);
    }

    public function testAPdsInTroubleIsUnreachable(): void
    {
        $access = $this->signIn();
        FakeAtProtoNetwork::refuseRequestsTo('pds.fake.test', status: 503, error: 'ServiceUnavailable');

        $this->expectException(ProviderUnreachable::class);

        $this->repo->applyWrites($access, [self::create('first')]);
    }

    private function signIn(): PdsAccess
    {
        return new PdsAccess(FakeAtProtoNetwork::pds(), FakeTokens::ofAlice($this->http), nonce: null);
    }

    private static function create(string $key): Write
    {
        return Write::create(self::COLLECTION, $key, ['feedUrl' => "https://example.com/{$key}.xml"]);
    }
}
