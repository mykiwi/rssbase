<?php

declare(strict_types=1);

namespace App\Article;

/**
 * Where an article of a followed feed stands for an account.
 */
enum ReadingState: string
{
    case Unread = 'unread';
    case Read = 'read';

    /** Older than the subscription: the feed no longer published it when the account subscribed. */
    case Earlier = 'earlier';
}
