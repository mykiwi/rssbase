<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * The failure that an administrator triggers on /admin/sentry, to see it arrive in Sentry. Its message names the page.
 */
final class SentryTestException extends \RuntimeException
{
    public function __construct(SentryTest $test)
    {
        parent::__construct($test->message());
    }
}
