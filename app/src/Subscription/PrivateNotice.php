<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The flash messages about the places of the subscriptions, which "Subscriptions", "Articles" and the page of a feed
 * show (subscriptions/_notices.html.twig): the login leads to "Articles".
 */
final class PrivateNotice
{
    public const string FLASH = 'subscriptions';

    /** A private subscription went to RssBase: the provider offers no library. */
    public const string KEPT_LOCALLY = 'kept_locally';

    /** The subscriptions that RssBase kept moved to the library at the login. */
    public const string MOVED = 'moved';

    /** A subscription moved to its new address, but the record of the old one stays in the account. */
    public const string OLD_ADDRESS_KEPT = 'old_address_kept';
}
