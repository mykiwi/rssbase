<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The copies of one subscription, at least one.
 */
final readonly class Copies
{
    /**
     * @param non-empty-list<StoredRecord> $records
     */
    private function __construct(
        public array $records,
    ) {}

    public static function one(Place $place, string $key): self
    {
        return new self([new StoredRecord($place, $key)]);
    }

    /**
     * Where the subscription lives: a private copy wins over a public one, as the user wanted the feed private, or a
     * change of visibility stopped half way. The library wins over RssBase, where a copy waits for it.
     */
    public function place(): Place
    {
        $places = array_map(static fn(StoredRecord $copy): Place => $copy->place, $this->records);

        return array_find([Place::Space, Place::Local], static fn(Place $place): bool => \in_array(
            $place,
            $places,
            strict: true,
        )) ?? Place::Repository;
    }

    /**
     * @return list<string> the keys of the copies in this place
     */
    public function keysIn(Place $place): array
    {
        return array_values(array_map(
            static fn(StoredRecord $copy): string => $copy->key,
            array_filter($this->records, static fn(StoredRecord $copy): bool => $place === $copy->place),
        ));
    }

    /**
     * The copies that remain once those in one place are deleted: a private copy remains when the public one goes.
     */
    public function without(Place $place): self
    {
        $records = array_values(array_filter(
            $this->records,
            static fn(StoredRecord $copy): bool => $place !== $copy->place,
        ));

        if ([] === $records) {
            throw new \LogicException('A subscription keeps one copy at least.');
        }

        return new self($records);
    }

    public function with(self $other): self
    {
        return new self(array_values(array_unique([...$this->records, ...$other->records], \SORT_REGULAR)));
    }
}
