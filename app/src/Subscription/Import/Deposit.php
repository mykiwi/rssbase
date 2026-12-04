<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * What became of a file that the user sent.
 */
enum Deposit
{
    /** Its new feeds wait for the review. */
    case Reviewed;

    /** An import of the account is running: its page writes its feeds, and a new file waits for its end. */
    case Running;

    case NotOpml;
    case NoFeed;
    case AllFollowed;

    /** More new feeds than a review sends back. */
    case TooMany;
}
