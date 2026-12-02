<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Space\SpaceRef;

/**
 * The personal space of an account that holds its private data for RssBase: io.rssbase.feed.library.
 *
 * @see ../../../lexicons/README.md
 */
final class Library
{
    public const string TYPE = 'io.rssbase.feed.library';

    public static function of(Did $account): SpaceRef
    {
        return SpaceRef::personal($account, self::TYPE);
    }
}
