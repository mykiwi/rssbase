<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * An import that a login started: for a while, "My feeds" listens for its end on the Mercure hub, on the topic of the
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

    public static function isPending(SessionInterface $session, int $now): bool
    {
        $startedAt = self::timestamp($session->get(self::STARTED_AT));

        return null !== $startedAt && ($now - $startedAt) < self::WINDOW;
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
