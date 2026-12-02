<?php

declare(strict_types=1);

namespace App\Subscription;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * What the user typed in the form of "Subscriptions" before the provider asked for an approval: it waits in the
 * session, never in an address, as it may hold a secret, and fills the form again once, at the return.
 */
final class SubscriptionDraft
{
    private const string KEY = 'rssbase.subscription_draft';

    public static function keep(SessionInterface $session, string $address, Visibility $visibility): void
    {
        $session->set(self::KEY, ['address' => $address, 'private' => Visibility::Private === $visibility]);
    }

    /**
     * @return ?array{address: string, private: bool}
     */
    public static function take(SessionInterface $session): ?array
    {
        return self::draftOf($session->remove(self::KEY));
    }

    /**
     * @return ?array{address: string, private: bool}
     */
    private static function draftOf(mixed $draft): ?array
    {
        return (
            \is_array($draft) && \is_string($draft['address'] ?? null)
                ? ['address' => $draft['address'], 'private' => true === ($draft['private'] ?? false)]
                : null
        );
    }
}
