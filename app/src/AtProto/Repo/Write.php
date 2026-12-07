<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

/**
 * One operation of com.atproto.repo.applyWrites or com.atproto.space.applyWrites: the creation, the update or the
 * deletion of a record.
 *
 * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/com/atproto/repo/applyWrites.json
 * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/com/atproto/space/applyWrites.json
 */
final readonly class Write
{
    /**
     * @param 'create'|'update'|'delete' $type
     * @param ?array<string, mixed>      $value the record, for a creation or an update
     */
    private function __construct(
        private string $type,
        private string $collection,
        private string $key,
        private ?array $value,
    ) {}

    /**
     * @param array<string, mixed> $value the record, without its "$type", which is the collection
     */
    public static function create(string $collection, string $key, array $value): self
    {
        return new self('create', $collection, $key, ['$type' => $collection, ...$value]);
    }

    /**
     * Writes again a record that the place holds: the operation fails when it holds none under this key.
     *
     * @param array<string, mixed> $value the record, without its "$type", which is the collection
     */
    public static function update(string $collection, string $key, array $value): self
    {
        return new self('update', $collection, $key, ['$type' => $collection, ...$value]);
    }

    public static function delete(string $collection, string $key): self
    {
        return new self('delete', $collection, $key, value: null);
    }

    /**
     * @param string $method the NSID of the applyWrites that sends it, which names the type of the operation
     *
     * @return array<string, mixed>
     */
    public function operation(string $method): array
    {
        $operation = ['$type' => "{$method}#{$this->type}", 'collection' => $this->collection, 'rkey' => $this->key];

        return null === $this->value ? $operation : [...$operation, 'value' => $this->value];
    }
}
