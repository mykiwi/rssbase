<?php

declare(strict_types=1);

namespace App\Subscription;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The feed that "Choose a feed" followed, which waits in the session for the list of articles that the page leads back
 * to: the list shows its message with "Undo" once, as after "Subscribe" of a line.
 */
final readonly class FollowedFromChoice
{
    private const string KEY = 'rssbase.followed_from_choice';

    public function __construct(
        private RequestStack $requests,
    ) {}

    public function keep(SiteSubscription $subscribed): void
    {
        $this->requests->getSession()->set(self::KEY, $subscribed);
    }

    public function take(): ?SiteSubscription
    {
        $request = $this->requests->getCurrentRequest();

        return null !== $request && $request->hasPreviousSession()
            ? self::subscriptionOf($request->getSession()->remove(self::KEY))
            : null;
    }

    private static function subscriptionOf(mixed $kept): ?SiteSubscription
    {
        return $kept instanceof SiteSubscription ? $kept : null;
    }
}
