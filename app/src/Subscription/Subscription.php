<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Repo\Record;
use App\AtProto\Repo\RecordDatetime;
use App\Feed\Feed;
use App\Feed\FeedAddress;
use App\Feed\FeedTitle;

/**
 * A line of "Subscriptions": a feed that the account follows, and the copies that say so. A client that does not derive
 * the key from the address may have written a second record for the same feed, and a change of visibility that stopped
 * half way leaves a public copy and a private one: unsubscribing deletes all.
 *
 * @see ../../../lexicons/README.md
 */
final readonly class Subscription
{
    public const string COLLECTION = 'io.rssbase.feed.subscription';

    /**
     * Computed once: sorting and indexing the hundreds of subscriptions of an account ask for it thousands of times, and
     * its digest costs tens of microseconds.
     */
    private string $key;

    public function __construct(
        public FeedAddress $feed,
        public ?string $title,
        public ?string $siteUrl,
        public \DateTimeImmutable $createdAt,
        public Copies $copies,
    ) {
        $this->key = $feed->recordKey();
    }

    public static function follow(Feed $feed, \DateTimeImmutable $now, Place $place): self
    {
        return new self(
            $feed->address,
            $feed->title,
            $feed->siteUrl,
            $now,
            Copies::one($place, $feed->address->recordKey()),
        );
    }

    public static function fromRecord(Record $record, Place $place): ?self
    {
        $feed = FeedAddress::tryFrom($record->value->string('feedUrl') ?? '');
        $createdAt = RecordDatetime::read($record->value->string('createdAt'));

        if (null === $feed || null === $createdAt) {
            return null;
        }

        $siteUrl = FeedAddress::tryFrom($record->value->string('siteUrl') ?? '')?->value;

        return new self(
            $feed,
            FeedTitle::of($record->value->string('title')),
            $siteUrl,
            $createdAt,
            Copies::one($place, $record->key),
        );
    }

    /**
     * The key that RssBase gives the record of this feed.
     */
    public function key(): string
    {
        return $this->key;
    }

    /**
     * The same subscription, written anew in one place, with its title and its date.
     */
    public function in(Place $place): self
    {
        return new self($this->feed, $this->title, $this->siteUrl, $this->createdAt, Copies::one($place, $this->key()));
    }

    /**
     * The same subscription, once its copies in one place are deleted.
     */
    public function without(Place $place): self
    {
        return new self($this->feed, $this->title, $this->siteUrl, $this->createdAt, $this->copies->without($place));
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
     * Two copies of one feed make one line, with the oldest date: the account follows the feed since then.
     */
    public function merged(self $other): self
    {
        [$oldest, $newest] = $other->createdAt < $this->createdAt ? [$other, $this] : [$this, $other];

        return new self(
            $oldest->feed,
            $oldest->title ?? $newest->title,
            $oldest->siteUrl ?? $newest->siteUrl,
            $oldest->createdAt,
            $oldest->copies->with($newest->copies),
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
