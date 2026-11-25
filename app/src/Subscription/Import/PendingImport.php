<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * An import that a login started: for a while, "Subscriptions" listens for its end on the Mercure hub, on the topic of the
 * account, and reads the list again when it comes.
 */
final class PendingImport
{
    private const string STARTED_AT = 'rssbase.import_started_at';

    /**
     * Seconds after the login: an import takes a few, and the subscriber token of the page expires with this window.
     */
    public const int WINDOW = 120;

    public static function start(SessionInterface $session, int $now): void
    {
        $session->set(self::STARTED_AT, $now);
    }

    /**
     * @return ?int when the window of the import that the login started ends, as a Unix timestamp, or null once it
     *              has ended
     */
    public static function endOf(SessionInterface $session, int $now): ?int
    {
        $startedAt = self::timestamp($session->get(self::STARTED_AT));
        $endsAt = null === $startedAt ? null : $startedAt + self::WINDOW;

        return null !== $endsAt && $now < $endsAt ? $endsAt : null;
    }

    public static function topicOf(Did $did): string
    {
        return "urn:rssbase:import:{$did->value}";
    }

    private static function timestamp(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }
}
