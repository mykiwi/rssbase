<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * The checks of applyWrites in the fake PDS, and the records a batch leaves.
 */
final readonly class FakeRepositoryWrites
{
    private const int MAX_WRITES = 200;

    /**
     * @param array{did: string, scope: string} $grant what the access token grants
     */
    public function __construct(
        private array $grant,
    ) {}

    /**
     * @param list<JsonObject> $writes
     *
     * @return array{int, string}|null the status and the error of a refused batch
     */
    public function refusal(JsonObject $body, array $writes): ?array
    {
        if ($body->string('repo') !== $this->grant['did']) {
            return [403, 'InvalidRequest'];
        }

        if ([] === $writes || \count($writes) > self::MAX_WRITES) {
            return [400, 'InvalidRequest'];
        }

        foreach ($writes as $write) {
            if (!$this->allows(FakeField::text($write, name: 'collection'))) {
                return [403, 'InsufficientScope'];
            }
        }

        return null;
    }

    /**
     * @param array<string, array<string, array<string, array<array-key, mixed>>>> $records
     * @param list<JsonObject>                                                   $writes
     *
     * @return array<string, array<string, array<string, array<array-key, mixed>>>>|null the records after the batch,
     *                                                                                   or null when one write fails
     */
    public static function applied(array $records, string $did, array $writes): ?array
    {
        foreach ($writes as $write) {
            $collection = FakeField::text($write, name: 'collection');
            $key = FakeField::text($write, name: 'rkey');
            $exists = \array_key_exists($key, $records[$did][$collection] ?? []);

            switch ([$write->string('$type'), $exists]) {
                case ['com.atproto.repo.applyWrites#create', false]:
                    $records[$did][$collection][$key] = $write->object('value')?->all() ?? [];
                    break;
                case ['com.atproto.repo.applyWrites#update', true]:
                    $records[$did][$collection][$key] = $write->object('value')?->all() ?? [];
                    break;
                case ['com.atproto.repo.applyWrites#delete', true]:
                    unset($records[$did][$collection][$key]);
                    break;
                default:
                    return null;
            }
        }

        return $records;
    }

    private function allows(string $collection): bool
    {
        $permissions = explode(' ', $this->grant['scope']);

        return [] !== array_intersect(['repo:*', "repo:{$collection}", 'transition:generic'], $permissions);
    }
}
