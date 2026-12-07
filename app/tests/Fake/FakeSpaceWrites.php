<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * applyWrites and createSpace in the personal space of the account of the token, in the fake PDS: a batch applies in
 * full or not at all, and a creation on an existing key fails it, as in the reference PDS.
 */
final class FakeSpaceWrites
{
    /**
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $all by DID, collection and key
     *
     * @return array{int, array<string, mixed>, ?array<string, array<string, array<string, array<array-key, mixed>>>>}
     */
    public static function apply(array $all, string $did, JsonObject $request): array
    {
        if (!\array_key_exists($did, $all)) {
            return [400, ['error' => 'SpaceNotFound'], null];
        }

        $records = $all[$did];
        foreach ($request->objects('writes') as $write) {
            $collection = FakeField::text($write, name: 'collection');
            $key = FakeField::text($write, name: 'rkey');
            $exists = \array_key_exists($key, $records[$collection] ?? []);

            switch ([$write->string('$type'), $exists]) {
                case ['com.atproto.space.applyWrites#create', false]:
                    $records[$collection][$key] = $write->object('value')?->all() ?? [];
                    break;
                case ['com.atproto.space.applyWrites#update', true]:
                    $records[$collection][$key] = $write->object('value')?->all() ?? [];
                    break;
                case ['com.atproto.space.applyWrites#delete', true]:
                    unset($records[$collection][$key]);
                    break;
                default:
                    return [400, ['error' => $exists ? 'RecordAlreadyExists' : 'RecordNotFound'], null];
            }
        }

        $all[$did] = $records;

        return [200, ['results' => []], $all];
    }

    /**
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $all by DID, collection and key
     *
     * @return array{int, array<string, mixed>, ?array<string, array<string, array<string, array<array-key, mixed>>>>}
     */
    public static function create(array $all, string $did): array
    {
        if (\array_key_exists($did, $all)) {
            return [400, ['error' => 'SpaceAlreadyExists'], null];
        }

        $all[$did] = [];

        return [200, ['space' => "at:space/{$did}/" . FakeSpaces::TYPE . '/self'], $all];
    }
}
