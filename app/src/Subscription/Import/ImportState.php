<?php

declare(strict_types=1);

namespace App\Subscription\Import;

enum ImportState: string
{
    /** The feeds of the file wait for the choices of the user: nothing is written. */
    case Review = 'review';

    /** The worker opens the feeds, and the page of the import writes them in the account. */
    case Running = 'running';

    /** Every feed is written: the import keeps its summary until the next one. */
    case Done = 'done';
}
