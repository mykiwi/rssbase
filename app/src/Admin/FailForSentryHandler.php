<?php

declare(strict_types=1);

namespace App\Admin;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class FailForSentryHandler
{
    public function __invoke(FailForSentry $message): never
    {
        throw new SentryTestException(SentryTest::Worker);
    }
}
