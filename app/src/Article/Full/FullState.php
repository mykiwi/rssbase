<?php

declare(strict_types=1);

namespace App\Article\Full;

/**
 * Where the full article stands, for every reader of its feed.
 */
enum FullState: string
{
    case Requested = 'requested';
    case Fetched = 'fetched';
    case Failed = 'failed';
}
