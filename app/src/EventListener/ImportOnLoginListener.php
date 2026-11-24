<?php

declare(strict_types=1);

namespace App\EventListener;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Security\AtProtoUser;
use App\Security\AuthorizationFlow;
use App\Subscription\AccountPds;
use App\Subscription\Import\ImportFromSkyreader;
use App\Subscription\Import\PendingImport;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Starts the import of the subscriptions of Skyreader at each login of an account that granted the write: the worker
 * checks that the account has no subscription in RssBase yet. The login never waits for it, nor fails with it.
 */
final readonly class ImportOnLoginListener
{
    public function __construct(
        private AuthorizationFlow $flow,
        private AccountPds $accountPds,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private ClockInterface $clock,
    ) {}

    #[AsEventListener]
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        $session = $event->getRequest()->getSession();
        $tokens = $this->flow->tokens($session);

        if (!$user instanceof AtProtoUser || !$user->canWrite || null === $tokens) {
            return;
        }

        try {
            $this->bus->dispatch(new ImportFromSkyreader($this->accountPds->of($tokens->did), $tokens));
            PendingImport::start($session, $this->clock->now()->getTimestamp());
        } catch (AccountNotFound|ProviderUnreachable|MessengerException $exception) {
            $this->logger->warning('The import of the subscriptions of Skyreader did not start.', [
                'did' => $tokens->did->value,
                'exception' => $exception,
            ]);
        }
    }
}
