<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The flash messages about the private subscriptions, which "Subscriptions" and "Articles" show
 * (subscriptions/_notices.html.twig): the login leads to "Articles".
 */
final class PrivateNotice
{
    public const string FLASH = 'subscriptions';

    /** A private subscription went to RssBase: the provider offers no library. */
    public const string KEPT_LOCALLY = 'kept_locally';

    /** The subscriptions that RssBase kept moved to the library at the login. */
    public const string MOVED = 'moved';
}
