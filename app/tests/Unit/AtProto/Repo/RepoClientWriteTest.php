<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Repo;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\Identity;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\ClientIdentity;
use App\AtProto\OAuth\OAuthClient;
use App\AtProto\OAuth\State;
use App\AtProto\OAuth\TokenSet;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use App\Tests\Fake\FakeRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Routing\RequestContext;

final class RepoClientWriteTest extends TestCase
{
    private const string COLLECTION = 'io.rssbase.feed.subscription';
    private const string APPLY_WRITES = 'POST ' . FakeAtProtoNetwork::PDS . '/xrpc/com.atproto.repo.applyWrites';

    private MockHttpClient $http;
    private RepoClient $repo;
    private Did $alice;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->http = new MockHttpClient(new FakeAtProtoNetwork());
        $this->repo = new RepoClient($this->http);
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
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
        $context = new RequestContext(host: 'rssbase.example');
        $client = new OAuthClient(
            $this->http,
            new ClientIdentity('', 'atproto repo:io.rssbase.feed.subscription', 'RssBase', $context),
        );
        $server = new AuthorizationServerLocator($this->http)->forPds(FakeAtProtoNetwork::pds());
        $alice = new Identity($this->alice, Handle::fromString(FakeAtProtoNetwork::ALICE), FakeAtProtoNetwork::pds());
        $pushed = $client->authorize($server, new State('state-1'), $alice);
        $query = [];
        parse_str(
            (string) parse_url(
                FakeAuthorizationServer::answer($pushed->redirectUrl->value, FakeAtProtoNetwork::ALICE_DID),
                \PHP_URL_QUERY,
            ),
            $query,
        );

        return $client->exchangeCode($pushed->pending, \is_string($query['code'] ?? null) ? $query['code'] : '');
    }

    private static function create(string $key): Write
    {
        return Write::create(self::COLLECTION, $key, ['feedUrl' => "https://example.com/{$key}.xml"]);
    }
}
