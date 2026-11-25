<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Repo\Record;
use App\AtProto\Repo\RecordDatetime;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedTitle;

/**
 * A line of "Subscriptions": a feed that the account follows, and the keys of the records that say so. A client that does
 * not derive the key from the address may have written a second record for the same feed: unsubscribing deletes all.
 *
 * @see ../../../lexicons/README.md
 */
final readonly class Subscription
{
    public const string COLLECTION = 'io.rssbase.feed.subscription';

    /**
     * @param non-empty-list<string> $recordKeys
     */
    public function __construct(
        public FeedAddress $feed,
        public ?string $title,
        public ?string $siteUrl,
        public \DateTimeImmutable $createdAt,
        public array $recordKeys,
    ) {}

    public static function follow(Feed $feed, \DateTimeImmutable $now): self
    {
        return new self($feed->address, $feed->title, $feed->siteUrl, $now, [$feed->address->recordKey()]);
    }

    public static function fromRecord(Record $record): ?self
    {
        $feed = FeedAddress::tryFrom($record->value->string('feedUrl') ?? '');
        $createdAt = RecordDatetime::read($record->value->string('createdAt'));

        if (null === $feed || null === $createdAt) {
            return null;
        }

        $siteUrl = FeedAddress::tryFrom($record->value->string('siteUrl') ?? '')?->value;

        return new self($feed, FeedTitle::of($record->value->string('title')), $siteUrl, $createdAt, [$record->key]);
    }

    /**
     * The key that RssBase gives the record of this feed.
     */
    public function key(): string
    {
        return $this->feed->recordKey();
    }

    public function displayTitle(): string
    {
        return $this->title ?? $this->feed->value;
    }

    public function link(): string
    {
        return $this->siteUrl ?? $this->feed->value;
    }

    /**
     * Two records of one feed make one line, with the oldest date: the account follows the feed since then.
     */
    public function merged(self $other): self
    {
        [$oldest, $newest] = $other->createdAt < $this->createdAt ? [$other, $this] : [$this, $other];

        return new self(
            $oldest->feed,
            $oldest->title ?? $newest->title,
            $oldest->siteUrl ?? $newest->siteUrl,
            $oldest->createdAt,
            array_values(array_unique([...$oldest->recordKeys, ...$newest->recordKeys])),
        );
    }

    /**
     * @return array<string, string> the value of its record, without "$type"
     */
    public function record(): array
    {
        return array_filter(
            [
                'feedUrl' => $this->feed->value,
                'siteUrl' => $this->siteUrl,
                'title' => $this->title,
                'createdAt' => RecordDatetime::write($this->createdAt),
            ],
            static fn(?string $value): bool => null !== $value,
        );
    }
}
