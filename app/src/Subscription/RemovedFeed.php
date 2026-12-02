<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Repo\RecordDatetime;
use App\Feed\FeedAddress;

/**
 * A subscription just deleted, which "Undo" writes again with its first date. Plain strings, as a prop of a live
 * component: Live rebuilds it from the browser, and signs it so that the browser cannot change it.
 */
final class RemovedFeed
{
    public string $feedUrl = '';
    public ?string $title = null;
    public ?string $siteUrl = null;

    /** RFC 3339, as the record keeps it. */
    public string $createdAt = '';

    /** Where it lived: "Undo" writes it there again. */
    public string $place = 'repository';

    public static function of(Subscription $subscription): self
    {
        $removed = new self();
        $removed->feedUrl = $subscription->feed->value;
        $removed->title = $subscription->title;
        $removed->siteUrl = $subscription->siteUrl;
        $removed->createdAt = RecordDatetime::write($subscription->createdAt);
        $removed->place = $subscription->copies->place()->value;

        return $removed;
    }

    public function subscription(): ?Subscription
    {
        $feed = FeedAddress::tryFrom($this->feedUrl);
        $createdAt = RecordDatetime::read($this->createdAt);

        return null === $feed || null === $createdAt
            ? null
            : new Subscription(
                $feed,
                $this->title,
                $this->siteUrl,
                $createdAt,
                Copies::one(Place::tryFrom($this->place) ?? Place::Repository, $feed->recordKey()),
            );
    }

    public function displayTitle(): string
    {
        return $this->title ?? $this->feedUrl;
    }

    /**
     * The key of the record, which names the line of the feed in the page.
     */
    public function key(): string
    {
        return FeedAddress::tryFrom($this->feedUrl)?->recordKey() ?? '';
    }
}
