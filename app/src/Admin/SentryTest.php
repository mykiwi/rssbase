<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * The three failures of /admin/sentry.
 */
enum SentryTest: string
{
    case Exception = 'exception';
    case Worker = 'worker';
    case Log = 'log';

    public function message(): string
    {
        return "Test of the Sentry integration from /admin/sentry ({$this->value}).";
    }
}
