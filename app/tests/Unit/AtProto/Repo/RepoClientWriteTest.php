<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Repo;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\OAuth\TokenSet;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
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
        $this->repo = new RepoClient($this->http);
    }

    public function testAWriteAsksForTheNonceOfThePdsOnceThenKeepsIt(): void
    {
        $tokens = $this->signIn();

        $nonce = $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('first')], nonce: null);
        $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('second')], $nonce);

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
        $tokens = $this->signIn();

        $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('first')], nonce: null);

        static::assertSame(
            ['first'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
        );
    }

    public function testTheWritesOfABatchApplyTogether(): void
    {
        $tokens = $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'kept', value: [
            'feedUrl' => 'https://a.test/',
        ]);

        $this->repo->applyWrites(
            FakeAtProtoNetwork::pds(),
            $tokens,
            [
                self::create('new'),
                Write::delete(self::COLLECTION, key: 'kept'),
            ],
            nonce: null,
        );

        static::assertSame(
            ['new'],
            array_keys(FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
        );
        static::assertSame(
            ['$type' => self::COLLECTION, 'feedUrl' => 'https://example.com/new.xml'],
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)['new'] ?? null,
        );
    }

    public function testABatchWithAFailingWriteLeavesTheRepositoryAsItWas(): void
    {
        $tokens = $this->signIn();
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'taken', value: [
            'feedUrl' => 'https://a.test/',
        ]);

        try {
            $this->repo->applyWrites(
                FakeAtProtoNetwork::pds(),
                $tokens,
                [
                    self::create('new'),
                    self::create('taken'),
                ],
                nonce: null,
            );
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
        $tokens = $this->signIn();

        $this->expectException(WriteRefused::class);

        $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('first')], nonce: null);
    }

    public function testAnExpiredAccessTokenIsRefused(): void
    {
        FakeAuthorizationServer::issueAccessTokensFor(0);
        $tokens = $this->signIn();

        $this->expectException(WriteRefused::class);

        $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('first')], nonce: null);
    }

    public function testAPdsInTroubleIsUnreachable(): void
    {
        $tokens = $this->signIn();
        FakeAtProtoNetwork::refuseRequestsTo('pds.fake.test', status: 503, error: 'ServiceUnavailable');

        $this->expectException(ProviderUnreachable::class);

        $this->repo->applyWrites(FakeAtProtoNetwork::pds(), $tokens, [self::create('first')], nonce: null);
    }

    private function signIn(): TokenSet
    {
        return FakeTokens::ofAlice($this->http);
    }

    private static function create(string $key): Write
    {
        return Write::create(self::COLLECTION, $key, ['feedUrl' => "https://example.com/{$key}.xml"]);
    }
}
