<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Fails in the worker of Messenger, for /admin/sentry. Its transport does not try it again: one failure, one event.
 */
final readonly class FailForSentry {}
