<?php

declare(strict_types=1);

namespace App\Subscription\Exception;

use App\Subscription\LibraryState;

/**
 * The account may not keep a private subscription now: its provider serves spaces but the session does not hold the
 * access, or the provider did not answer clearly.
 */
final class PrivateUnavailable extends \RuntimeException
{
    public function __construct(
        public readonly LibraryState $state,
    ) {
        parent::__construct(\sprintf('A private subscription needs the access to the library (%s).', $state->name));
    }
}
