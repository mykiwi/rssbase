<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Feed\Feed;
use Symfony\Component\Uid\Uuid;

/**
 * The feed that "Subscribe" of a line just followed (SiteSubscriber), which "Undo" leaves. Plain strings, as a prop of
 * a live component: Live rebuilds it from the browser, and signs it so that the browser cannot name another feed.
 */
final class SiteSubscription
{
    /** The key of the record of the feed. */
    public string $key = '';

    /** The title of the feed, which the message names. */
    public string $title = '';

    /** The article of the line, in RFC 4122 form: after "Undo", the focus goes back to its button. */
    public string $article = '';

    public static function of(Feed $feed, Uuid $article): self
    {
        $subscribed = new self();
        $subscribed->key = $feed->address->recordKey();
        $subscribed->title = $feed->title ?? $feed->address->value;
        $subscribed->article = $article->toRfc4122();

        return $subscribed;
    }
}
