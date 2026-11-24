<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Repo;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\RepoClient;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class RepoClientReadTest extends TestCase
{
    private const string COLLECTION = 'io.rssbase.feed.subscription';

    private RepoClient $repo;
    private Did $alice;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->repo = new RepoClient(new MockHttpClient(new FakeAtProtoNetwork()));
        $this->alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }

    public function testTheListFollowsTheCursorsToTheLastRecord(): void
    {
        foreach (range(start: 1, end: 250) as $number) {
            FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, \sprintf('key%03d', $number), [
                'feedUrl' => "https://example.com/{$number}.xml",
            ]);
        }

        $records = $this->repo->listRecords(FakeAtProtoNetwork::pds(), $this->alice, self::COLLECTION);

        static::assertCount(250, $records);
        static::assertSame('key250', $records[0]->key);
        static::assertSame('https://example.com/250.xml', $records[0]->value->string('feedUrl'));
        static::assertCount(3, array_filter(FakeAtProtoNetwork::requests(), static fn(
            string $request,
        ): bool => str_contains($request, 'com.atproto.repo.listRecords')));
    }

    public function testAnEmptyCollectionHasNoRecords(): void
    {
        static::assertFalse($this->repo->hasRecords(FakeAtProtoNetwork::pds(), $this->alice, self::COLLECTION));

        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'one', value: [
            'feedUrl' => 'https://a.test/',
        ]);

        static::assertTrue($this->repo->hasRecords(FakeAtProtoNetwork::pds(), $this->alice, self::COLLECTION));
    }

    public function testARecordIsReadByItsKey(): void
    {
        FakeRepository::put(FakeAtProtoNetwork::ALICE_DID, self::COLLECTION, key: 'one', value: [
            'feedUrl' => 'https://a.test/',
        ]);

        static::assertSame(
            'https://a.test/',
            $this
                ->repo->getRecord(FakeAtProtoNetwork::pds(), $this->alice, self::COLLECTION, key: 'one')
                ?->value->string('feedUrl'),
        );
        static::assertNull($this->repo->getRecord(
            FakeAtProtoNetwork::pds(),
            $this->alice,
            self::COLLECTION,
            key: 'two',
        ));
    }

    public function testAnUnreachablePdsCannotBeRead(): void
    {
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $this->expectException(ProviderUnreachable::class);

        $this->repo->listRecords(FakeAtProtoNetwork::pds(), $this->alice, self::COLLECTION);
    }
}
