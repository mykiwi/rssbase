<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * listRecords, getRecord and getLatestCommit in the fake PDS, which anyone may call: the records are public.
 */
final readonly class FakeRepositoryReads
{
    /**
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $records by DID, collection and key
     */
    public function __construct(
        private array $records,
    ) {}

    /**
     * Records come by key, the greatest first, as the reference PDS lists them.
     *
     * @return array{int, array<string, mixed>} the status and the body of the answer
     */
    public function list(JsonObject $query): array
    {
        $repo = FakeField::text($query, name: 'repo');
        $collection = FakeField::text($query, name: 'collection');
        $records = $this->records[$repo][$collection] ?? [];
        krsort($records, \SORT_STRING);
        $cursor = $query->string('cursor');
        $keys = array_values(array_filter(
            array_map(strval(...), array_keys($records)),
            static fn(string $key): bool => null === $cursor || strcmp($key, $cursor) < 0,
        ));
        $page = \array_slice($keys, offset: 0, length: (int) ($query->string('limit') ?? 50));
        $last = $page[\count($page) - 1] ?? null;

        return [
            200,
            [
                'records' => array_map(static fn(string $key): array => self::answer(
                    $repo,
                    $collection,
                    $key,
                    $records[$key] ?? [],
                ), $page),
                ...(\count($page) < \count($keys) && null !== $last ? ['cursor' => $last] : []),
            ],
        ];
    }

    /**
     * @return array{int, array<string, mixed>} the status and the body of the answer
     */
    public function get(JsonObject $query): array
    {
        $repo = FakeField::text($query, name: 'repo');
        $collection = FakeField::text($query, name: 'collection');
        $key = FakeField::text($query, name: 'rkey');
        $value = $this->records[$repo][$collection][$key] ?? null;

        return (
            null === $value
                ? [400, ['error' => 'RecordNotFound', 'message' => 'Could not locate record']]
                : [200, self::answer($repo, $collection, $key, $value)]
        );
    }

    /**
     * The revision changes with the records of the repository, as each commit of a PDS gives a new one.
     *
     * @return array{int, array<string, mixed>} the status and the body of the answer
     */
    public function latestCommit(JsonObject $query): array
    {
        $repo = $this->records[FakeField::text($query, name: 'did')] ?? [];

        return [200, ['cid' => 'bafyfakecommit', 'rev' => hash('xxh128', serialize($repo))]];
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<string, mixed>
     */
    private static function answer(string $repo, string $collection, string $key, array $value): array
    {
        return ['uri' => "at://{$repo}/{$collection}/{$key}", 'cid' => 'bafyfakerecord', 'value' => $value];
    }
}
