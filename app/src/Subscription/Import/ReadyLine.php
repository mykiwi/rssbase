<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\Feed;
use App\Subscription\Copies;
use App\Subscription\Place;
use App\Subscription\Subscription;

/**
 * A line that the worker opened, which waits to be written in the account.
 */
final readonly class ReadyLine
{
    /**
     * @param bool               $failed    whether the feed did not answer at the opening
     * @param Feed               $feed      the feed that the opening found, or the address and the title of the file
     * @param \DateTimeImmutable $createdAt the validation of the import, a millisecond earlier per line: the list of
     *                                      subscriptions, newest first, keeps the order of the file
     */
    public function __construct(
        public int $id,
        public ImportChoice $choice,
        public bool $failed,
        public Feed $feed,
        public \DateTimeImmutable $createdAt,
    ) {}

    public function key(): string
    {
        return $this->feed->address->recordKey();
    }

    public function subscriptionIn(Place $place): Subscription
    {
        return new Subscription(
            $this->feed->address,
            $this->feed->title,
            $this->feed->siteUrl,
            $this->createdAt,
            Copies::one($place, $this->key()),
        );
    }
}
