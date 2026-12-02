<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

/**
 * One operation of com.atproto.repo.applyWrites or com.atproto.space.applyWrites: the creation or the deletion of a
 * record.
 *
 * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/com/atproto/repo/applyWrites.json
 * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/com/atproto/space/applyWrites.json
 */
final readonly class Write
{
    /**
     * @param ?array<string, mixed> $value the record, for a creation
     */
    private function __construct(
        private string $collection,
        private string $key,
        private ?array $value,
    ) {}

    /**
     * @param array<string, mixed> $value the record, without its "$type", which is the collection
     */
    public static function create(string $collection, string $key, array $value): self
    {
        return new self($collection, $key, ['$type' => $collection, ...$value]);
    }

    public static function delete(string $collection, string $key): self
    {
        return new self($collection, $key, value: null);
    }

    /**
     * @param string $method the NSID of the applyWrites that sends it, which names the type of the operation
     *
     * @return array<string, mixed>
     */
    public function operation(string $method): array
    {
        $operation = ['collection' => $this->collection, 'rkey' => $this->key];

        return (
            null === $this->value
                ? ['$type' => "{$method}#delete", ...$operation]
                : ['$type' => "{$method}#create", ...$operation, 'value' => $this->value]
        );
    }
}
