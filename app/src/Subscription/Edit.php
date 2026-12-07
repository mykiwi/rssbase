<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Feed\Feed;

/**
 * What the screen "Edit" asks for a subscription: the title that the account chose, or none to show the one of the
 * feed, its categories, its visibility, and the feed of its new address when the address changes.
 */
final readonly class Edit
{
    public function __construct(
        public ?string $customTitle,
        public Categories $categories,
        public Visibility $visibility,
        public ?Feed $feed = null,
    ) {}

    /**
     * The same changes, at the address of this feed.
     */
    public function at(Feed $feed): self
    {
        return new self($this->customTitle, $this->categories, $this->visibility, $feed);
    }

    /**
     * The subscription with these changes, under the same address and with the same copies.
     */
    public function of(Subscription $subscription): Subscription
    {
        return new Subscription(
            $subscription->feed,
            $subscription->title,
            $subscription->siteUrl,
            $subscription->createdAt,
            $subscription->copies,
            $this->customTitle,
            $this->categories,
            $subscription->extra,
        );
    }
}
