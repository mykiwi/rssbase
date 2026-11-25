<?php

declare(strict_types=1);

namespace App\Mercure;

use App\Security\AtProtoUser;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Whether the page of the signed-in account listens on its topic, at each render: the page reads it again when an
 * update comes.
 */
final readonly class AccountListener
{
    public function __construct(
        private Security $security,
        private RequestStack $requests,
        private ClockInterface $clock,
    ) {}

    /**
     * A page that asks for readings listens for their ends. Out of a request, as in the worker, no page waits.
     */
    public function open(): void
    {
        $session = $this->requests->getCurrentRequest()?->hasSession() ? $this->requests->getSession() : null;
        if (null !== $session) {
            AccountListening::open($session, $this->clock->now()->getTimestamp());
        }
    }

    public function current(): ?Listening
    {
        $user = $this->security->getUser();
        $request = $this->requests->getCurrentRequest();
        $openedAt = $user instanceof AtProtoUser && null !== $request && $request->hasSession()
            ? AccountListening::openedAt($request->getSession(), $this->clock->now()->getTimestamp())
            : null;

        return null === $openedAt || !$user instanceof AtProtoUser
            ? null
            : new Listening(
                AccountListening::topicOf($user->did),
                new \DateTimeImmutable()->setTimestamp($openedAt),
                new \DateTimeImmutable()->setTimestamp($openedAt + AccountListening::WINDOW),
            );
    }
}
