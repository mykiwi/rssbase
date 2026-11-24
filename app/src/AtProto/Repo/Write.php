<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

/**
 * One operation of com.atproto.repo.applyWrites: the creation or the deletion of a record.
 *
 * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/com/atproto/repo/applyWrites.json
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
     * @return array<string, mixed>
     */
    public function operation(): array
    {
        $operation = ['collection' => $this->collection, 'rkey' => $this->key];

        return (
            null === $this->value
                ? ['$type' => 'com.atproto.repo.applyWrites#delete', ...$operation]
                : ['$type' => 'com.atproto.repo.applyWrites#create', ...$operation, 'value' => $this->value]
        );
    }
}
