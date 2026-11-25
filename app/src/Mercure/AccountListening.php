<?php

declare(strict_types=1);

namespace App\Mercure;

use App\AtProto\Identity\Did;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The window during which the pages of an account listen on the Mercure hub, on the topic of the account: an import
 * that the login started, or readings of feeds that the account waits for. The session keeps when the window opened.
 */
final class AccountListening
{
    private const string OPENED_AT = 'rssbase.listening_opened_at';

    /**
     * Seconds after the opening: an import or the readings of a few feeds take a few, and the subscriber token of the
     * page expires with this window.
     */
    public const int WINDOW = 120;

    /**
     * A new wait opens the window again from now.
     */
    public static function open(SessionInterface $session, int $now): void
    {
        $session->set(self::OPENED_AT, $now);
    }

    /**
     * @return ?int when the window opened, as a Unix timestamp, or null once it has ended
     */
    public static function openedAt(SessionInterface $session, int $now): ?int
    {
        $openedAt = self::timestamp($session->get(self::OPENED_AT));

        return null !== $openedAt && $now < ($openedAt + self::WINDOW) ? $openedAt : null;
    }

    public static function topicOf(Did $did): string
    {
        return "urn:rssbase:account:{$did->value}";
    }

    private static function timestamp(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }
}
