<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * What the session may do with the library of the account, which decides where a private subscription goes.
 */
enum LibraryState
{
    /** The session may read and write the library. */
    case Granted;

    /** The provider offers RssBase no library: it serves no spaces, or it refused the permission at the login. */
    case Unavailable;

    /** The provider serves spaces, but the session holds no access: approving RssBase again gives it. */
    case NotGranted;

    /** The provider did not answer clearly. */
    case Unknown;
}
