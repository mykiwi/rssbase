<?php

declare(strict_types=1);

namespace App\Mercure;

use App\AtProto\Identity\Did;
use App\Subscription\Import\PendingImport;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Exception\RuntimeException as MercureUnreachable;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Tells the pages of an account, on its private topic, that what they show changed. The pages read it again. An
 * update that the hub does not receive is lost: the page shows the change at its next rendering.
 */
final readonly class AccountHub
{
    public function __construct(
        private HubInterface $hub,
        private LoggerInterface $logger,
    ) {}

    public function announce(Did $did): void
    {
        try {
            $this->hub->publish(new Update(PendingImport::topicOf($did), data: '{}', private: true));
        } catch (MercureUnreachable $exception) {
            $this->logger->warning('An update of an account was not published.', ['exception' => $exception]);
        }
    }
}
