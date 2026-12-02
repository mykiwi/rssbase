<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Space;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Record;
use App\AtProto\Repo\Write;
use App\AtProto\Space\AuthorizedXrpc;
use App\AtProto\Space\Exception\SpaceRefused;
use App\AtProto\Space\PdsAccess;
use App\AtProto\Space\SpaceClient;
use App\AtProto\Space\SpaceRef;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeOutages;
use App\Tests\Fake\FakeSpaces;
use App\Tests\Fake\FakeTokens;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class SpaceClientTest extends TestCase
{
    private const string COLLECTION = 'io.rssbase.feed.subscription';
    private const string SCOPE = 'atproto space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=delete&manage=create';

    private const int MANY_RECORDS = 120;

    private MockHttpClient $http;
    private SpaceClient $spaces;
    private SpaceRef $space;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->http = new MockHttpClient(new FakeAtProtoNetwork());
        $this->spaces = new SpaceClient(new AuthorizedXrpc($this->http));
        $this->space = SpaceRef::personal(Did::fromString(FakeAtProtoNetwork::ALICE_DID), FakeSpaces::TYPE);
    }

    public function testTheFirstWriteCreatesTheSpaceAndTheNonceIsAskedOnce(): void
    {
        $access = $this->access();

        $this->spaces->applyWrites($access, $this->space, [Write::create(
            self::COLLECTION,
            key: 'first',
            value: self::value('first'),
        )]);
        $this->spaces->applyWrites($access, $this->space, [Write::create(
            self::COLLECTION,
            key: 'second',
            value: self::value('second'),
        )]);

        static::assertSame(
            ['first', 'second'],
            array_keys(FakeSpaces::records(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION)),
        );
        static::assertSame(
            ['second', 'first'],
            array_map(
                static fn(Record $record): string => $record->key,
                $this->spaces->listRecords($access, $this->space, self::COLLECTION),
            ),
        );
        // The first request goes again with the nonce; then the space is created and the write sent again.
        static::assertSame(
            [
                'POST com.atproto.space.applyWrites',
                'POST com.atproto.space.applyWrites',
                'POST com.atproto.space.createSpace',
                'POST com.atproto.space.applyWrites',
                'POST com.atproto.space.applyWrites',
                'GET com.atproto.space.listRecords',
            ],
            self::spaceRequests(),
        );
    }

    public function testASpaceThatDoesNotExistYetHoldsNoRecord(): void
    {
        $access = $this->access();

        static::assertSame([], $this->spaces->listRecords($access, $this->space, self::COLLECTION));
        static::assertFalse($this->spaces->hasRecord($access, $this->space, self::COLLECTION, key: 'first'));
        static::assertFalse(FakeSpaces::exists(FakeAtProtoNetwork::ALICE_DID));
    }

    public function testARecordIsFoundByItsKey(): void
    {
        FakeSpaces::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'first', value: self::value('first'));
        $access = $this->access();

        static::assertTrue($this->spaces->hasRecord($access, $this->space, self::COLLECTION, key: 'first'));
        static::assertFalse($this->spaces->hasRecord($access, $this->space, self::COLLECTION, key: 'second'));
    }

    public function testTheListFollowsTheCursors(): void
    {
        foreach (range(start: 1, end: self::MANY_RECORDS) as $number) {
            FakeSpaces::put(
                FakeAtProtoNetwork::ALICE_DID,
                self::COLLECTION,
                "feed{$number}",
                self::value("feed{$number}"),
            );
        }

        $records = $this->spaces->listRecords($this->access(), $this->space, self::COLLECTION);

        static::assertCount(self::MANY_RECORDS, $records);
    }

    public function testATokenThatDoesNotGrantTheSpaceIsRefused(): void
    {
        $access = new PdsAccess(FakeAtProtoNetwork::pds(), FakeTokens::ofAlice($this->http), nonce: null);

        $this->expectException(SpaceRefused::class);

        $this->spaces->listRecords($access, $this->space, self::COLLECTION);
    }

    public function testAPdsThatDoesNotAnswerIsUnreachable(): void
    {
        $access = $this->access();
        FakeOutages::makeUnreachable((string) parse_url(FakeAtProtoNetwork::PDS, \PHP_URL_HOST));

        $this->expectException(ProviderUnreachable::class);

        $this->spaces->applyWrites($access, $this->space, [Write::create(
            self::COLLECTION,
            key: 'first',
            value: self::value('first'),
        )]);
    }

    private function access(): PdsAccess
    {
        return new PdsAccess(FakeAtProtoNetwork::pds(), FakeTokens::ofAlice($this->http, self::SCOPE), nonce: null);
    }

    /**
     * @return array<string, string>
     */
    private static function value(string $key): array
    {
        return ['feedUrl' => "https://{$key}.example/feed.xml", 'createdAt' => '2026-12-02T10:00:00.000Z'];
    }

    /**
     * @return list<string> the method and the NSID of each request about a space
     */
    private static function spaceRequests(): array
    {
        $requests = [];
        foreach (FakeAtProtoNetwork::requests() as $request) {
            if (1 !== preg_match('~^(GET|POST) \S+/xrpc/(com\.atproto\.space\.\w+)~', $request, $match)) {
                continue;
            }

            $requests[] = "{$match[1]} {$match[2]}";
        }

        return $requests;
    }
}
