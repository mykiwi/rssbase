<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Whether the validation of a review sent the user to the provider for the library: the review that comes back says
 * so when the session still may not write it. The choices themselves wait in the lines of the review.
 */
final class ImportApproval
{
    private const string KEY = 'rssbase.import_approval';

    public static function ask(SessionInterface $session): void
    {
        $session->set(self::KEY, value: true);
    }

    public static function take(SessionInterface $session): bool
    {
        return true === $session->remove(self::KEY);
    }
}
