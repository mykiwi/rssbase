<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Feed\Feed;
use App\Feed\FeedAddress;

/**
 * A line of "Subscriptions": a feed that the account follows, and the copies that say so. A client that does not derive
 * the key from the address may have written a second record for the same feed, and a change of visibility that stopped
 * half way leaves a public copy and a private one: unsubscribing deletes all.
 *
 * @see ../../../lexicons/README.md
 * @see SubscriptionRecord for its record
 */
final readonly class Subscription
{
    public const string COLLECTION = 'io.rssbase.feed.subscription';

    /**
     * Computed once: sorting and indexing the hundreds of subscriptions of an account ask for it thousands of times, and
     * its digest costs tens of microseconds.
     */
    private string $key;

    public Categories $categories;

    /**
     * @param array<string, mixed> $extra the fields of the record that RssBase does not know, which another client
     *                                    wrote: writing the record again keeps them
     */
    // The fields of the record, which no smaller group would name better.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public FeedAddress $feed,
        public ?string $title,
        public ?string $siteUrl,
        public \DateTimeImmutable $createdAt,
        public Copies $copies,
        public ?string $customTitle = null,
        ?Categories $categories = null,
        public array $extra = [],
    ) {
        $this->key = $feed->recordKey();
        $this->categories = $categories ?? Categories::none();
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

    /**
     * The key that RssBase gives the record of this feed.
     */
    public function key(): string
    {
        return $this->key;
    }

    /**
     * The same subscription, written anew in one place, with all its fields and its date.
     */
    public function in(Place $place): self
    {
        return $this->withCopies(Copies::one($place, $this->key()));
    }

    /**
     * The same subscription, once its copies in one place are deleted.
     */
    public function without(Place $place): self
    {
        return $this->withCopies($this->copies->without($place));
    }

    /**
     * The title that the lists show: the one that the account chose, or else the one of the feed when the account
     * subscribed to it.
     */
    public function chosenTitle(): ?string
    {
        return $this->customTitle ?? $this->title;
    }

    public function displayTitle(): string
    {
        return $this->chosenTitle() ?? $this->feed->value;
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
            $oldest->customTitle ?? $newest->customTitle,
            $oldest->categories->names() === [] ? $newest->categories : $oldest->categories,
            [...$newest->extra, ...$oldest->extra],
        );
    }

    private function withCopies(Copies $copies): self
    {
        return new self(
            $this->feed,
            $this->title,
            $this->siteUrl,
            $this->createdAt,
            $copies,
            $this->customTitle,
            $this->categories,
            $this->extra,
        );
    }
}
