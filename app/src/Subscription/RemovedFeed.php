<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\JsonObject;

/**
 * A subscription just deleted, which "Undo" writes again: its whole record, with its first date, the title and the
 * categories that the account chose, and the fields that another client wrote. Plain strings, as a prop of a live
 * component: Live rebuilds it from the browser, and signs it so that the browser cannot change it.
 */
final class RemovedFeed
{
    /**
     * The flash of the subscription that the screen "Edit" deleted, which "Subscriptions" offers to put back.
     */
    public const string FLASH = 'unsubscribed';

    /** The value of the record, in JSON. */
    public string $record = '{}';

    /** Where it lived: "Undo" writes it there again. */
    public string $place = 'repository';

    public static function of(Subscription $subscription): self
    {
        $removed = new self();
        $removed->record = json_encode(
            SubscriptionRecord::value($subscription),
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        );
        $removed->place = $subscription->copies->place()->value;

        return $removed;
    }

    public function subscription(): ?Subscription
    {
        return SubscriptionRecord::fromValue(
            JsonObject::fromJson($this->record),
            Place::tryFrom($this->place) ?? Place::Repository,
        );
    }

    public function displayTitle(): string
    {
        return $this->subscription()?->displayTitle() ?? '';
    }

    /**
     * The key of the record, which names the line of the feed in the page.
     */
    public function key(): string
    {
        return $this->subscription()?->key() ?? '';
    }
}
