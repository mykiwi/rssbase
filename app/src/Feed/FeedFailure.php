<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * Why the last reading of a feed failed.
 */
enum FeedFailure: string
{
    /** No server, an error, a refusal or no answer in time. */
    case Unreachable = 'unreachable';

    /** An answer that is no RSS or Atom feed, or that is too large. */
    case Unreadable = 'unreadable';

    /** The server answers that the feed is gone: 404 or 410. */
    case NotFound = 'not_found';
}
