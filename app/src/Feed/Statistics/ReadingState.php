<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * What RssBase did with a feed on a day in UTC.
 */
enum ReadingState: string
{
    /** At least one reading, and no failure. */
    case Read = 'read';

    /** At least one reading that failed, even when another one succeeded that day. */
    case Failed = 'failed';

    /** No reading: no reader of the feed came back in 30 days, or RssBase did not run. */
    case Unread = 'unread';

    /** Before the first reading that RssBase kept for the feed. */
    case BeforeTheHistory = 'before';
}
