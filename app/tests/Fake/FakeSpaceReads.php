<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * listRecords and getRecord in the personal space of the account of the token, in the fake PDS.
 */
final class FakeSpaceReads
{
    /**
     * Records come by key, the greatest first, as the reference PDS lists them.
     *
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $records by DID, collection and key
     *
     * @return array{int, array<string, mixed>}
     */
    public static function list(array $records, string $did, JsonObject $query): array
    {
        if (!\array_key_exists($did, $records)) {
            return [400, ['error' => 'SpaceNotFound']];
        }

        $collection = FakeField::text($query, name: 'collection');
        $inCollection = $records[$did][$collection] ?? [];
        krsort($inCollection, \SORT_STRING);
        $cursor = $query->string('cursor');
        $keys = array_values(array_filter(
            array_map(strval(...), array_keys($inCollection)),
            static fn(string $key): bool => null === $cursor || strcmp($key, $cursor) < 0,
        ));
        $page = \array_slice($keys, offset: 0, length: (int) ($query->string('limit') ?? 50));
        $last = $page[\count($page) - 1] ?? null;

        return [
            200,
            [
                'records' => array_map(static fn(string $key): array => [
                    'collection' => $collection,
                    'rkey' => $key,
                    'cid' => 'bafyfakerecord',
                    'value' => $inCollection[$key] ?? [],
                ], $page),
                ...(\count($page) < \count($keys) && null !== $last ? ['cursor' => $last] : []),
            ],
        ];
    }

    /**
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $records by DID, collection and key
     *
     * @return array{int, array<string, mixed>}
     */
    public static function get(array $records, string $did, JsonObject $query): array
    {
        $collection = FakeField::text($query, name: 'collection');
        $key = FakeField::text($query, name: 'rkey');

        if (!\array_key_exists($did, $records)) {
            return [400, ['error' => 'SpaceNotFound']];
        }

        $value = $records[$did][$collection][$key] ?? null;

        return (
            null === $value
                ? [400, ['error' => 'RecordNotFound']]
                : [
                    200,
                    [
                        'uri' => "at:space/{$did}/" . FakeSpaces::TYPE . "/self/{$did}/{$collection}/{$key}",
                        'cid' => 'bafyfakerecord',
                        'value' => $value,
                    ],
                ]
        );
    }
}
