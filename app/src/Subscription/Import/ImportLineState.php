<?php

declare(strict_types=1);

namespace App\Subscription\Import;

enum ImportLineState: string
{
    /** In the review: the user may still change the choice. */
    case Review = 'review';

    /** Validated, and sent to the worker, which has not opened it yet. */
    case Pending = 'pending';

    /** Opened: the feed, its address and its title wait to be written in the account. */
    case Opened = 'opened';

    /** The feed did not answer at the opening: it is written all the same, and marked as failing. */
    case Failed = 'failed';
}
